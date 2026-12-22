const assert = require('node:assert/strict');
const {execFile} = require('node:child_process');
const http = require('node:http');
const path = require('node:path');
const {test} = require('node:test');
const {promisify} = require('node:util');

const run = promisify(execFile);
const primary = 'gemma-4-31b-it', fallback = 'gemma-4-26b-a4b-it';
const question = 'Which programmes are available?';
const fixture = path.join(__dirname, 'fixtures/agent-failover.php');

test('chat failover counts verified answers and isolates each model exchange', async t => {
    let calls, scenarios;
    const server = http.createServer(async (req,res) => {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const payload = JSON.parse(raw);
        if (req.url === '/compatible/chat/completions') {
            calls.push('compatible');
            const message = scenarios[primary] === 'malformed' ? {tool_calls:'invalid'} : {content:'Unverified fixture text'};
            res.end(JSON.stringify({choices:[{finish_reason:'stop',message}]}));
            return;
        }
        const model = req.url.split('/').at(-1).split(':')[0];
        const action = scenarios[model];
        const result = payload.contents.at(-1).parts[0].functionResponse;
        calls.push([model, result?.name ?? 'initial']);
        if (action === 'outage') {
            res.writeHead(503).end(JSON.stringify({error:{message:'Confidential fixture diagnostic'}}));
            return;
        }
        let part = {text:'Unverified fixture text'};
        if (action === 'greeting') part = {text:'Hello there!'};
        if (action === 'bare') part = {text:'Question: Fixture scaffold\n25'};
        if (action === 'echo') part = {text:'I am the support assistant.'};
        if (['lookup','truncated','wrong'].includes(action)) {
            const name = action === 'wrong' ? 'published_programme_detail' : 'published_programmes';
            part = result ? {text:action === 'wrong' ? 'Two days.' : 'Question: Fixture scaffold\nTeam coaching is available.'}
                : {functionCall:{name,args:action === 'wrong' ? {slug:'coaching'} : {}}};
        }
        const finishReason = result && action === 'truncated' ? 'MAX_TOKENS' : 'STOP';
        res.end(JSON.stringify({candidates:[{content:{parts:[part]},finishReason}]}));
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    t.after(() => new Promise(resolve => server.close(resolve)));

    async function exercise(scope,first,second,{failures=2,active='primary',message=question,protocol='googleapis'}={}) {
        scenarios = {[primary]:first,[fallback]:second};
        calls = [];
        const {stdout} = await run('php',[fixture,scope,message,active,String(failures)],{
            env:{...process.env,BAPX_TEST_MODE:'1',AI_API_KEY:'synthetic-only',AGENT_MODEL:primary,
                BAPX_AI_ENDPOINT:'http://127.0.0.1:'+server.address().port+'/'+protocol},
            timeout:10000,
        });
        const result = JSON.parse(stdout);
        assert.equal(result.audit.surface,scope);
        assert.doesNotMatch(stdout,/Confidential fixture|synthetic-only|Unverified fixture text/);
        assert.doesNotMatch(JSON.stringify(result.audit),/Team coaching|Which programmes|Two days/);
        return result;
    }

    for (const scope of ['support','admin']) {
        const error = scope === 'support' ? 503 : 502;
        for (const failures of [0,1]) {
            const rejected = await exercise(scope,'direct','lookup',{failures});
            assert.equal(rejected.status,error);
            assert.deepEqual(rejected.failures,[failures+1,0]);
            assert.deepEqual(calls,[[primary,'initial']]);
        }
        for (const message of ['What wellness programs can I explore?', 'List the programme titles only.']) {
            const list = await exercise(scope,'direct','lookup',{message,failures:0});
            assert.equal(list.status,error);
            assert.equal(list.audit.steps[0].reason,'evidence_rejected');
        }
        const switched = await exercise(scope,'direct','lookup');
        assert.equal(switched.status,200);
        assert.equal(switched.active,fallback);
        assert.deepEqual(switched.failures,[0,0]);
        assert.equal(switched.body.response_mode,'model_with_retrieval');
        assert.equal(switched.body[scope === 'admin' ? 'answer' : 'reply'],'Team coaching is available.');
        assert.deepEqual(switched.body.sources,['/campaigns/coaching']);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],[fallback,'published_programmes']]);
        assert.equal(switched.audit.steps[0].outcome,'unusable_response');
        assert.equal(switched.audit.steps[0].reason,'evidence_rejected');
        assert.deepEqual(switched.providers.find(p=>p.model===primary).failure_types,{'Evidence check failed':1});

        const stale = await exercise(scope,'wrong','direct',{message:'How long is the published coaching programme?'});
        assert.equal(stale.status,error);
        assert.deepEqual(stale.failures,[0,1]);
        assert.deepEqual(stale.audit.sources,[]);
        assert.ok(!stale.body.a2ui && !stale.body.answer && !stale.body.reply);
        assert.deepEqual(stale.audit.steps.filter(s=>s.reason).map(s=>s.reason),['fact_mismatch','evidence_rejected']);

        const recovered = await exercise(scope,'lookup','echo',{active:'fallback'});
        assert.equal(recovered.status,200);
        assert.equal(recovered.active,primary);
        assert.equal(recovered.audit.steps[0].reason,'unusable_answer');
        const greeting = await exercise(scope,'greeting','direct',{message:'Hello'});
        assert.equal(greeting.status,200);
        assert.equal(greeting.body.response_mode,'model_direct');
        assert.deepEqual(greeting.failures,[0,0]);
        assert.deepEqual(calls,[[primary,'initial']]);

        const compatible = await exercise(scope,'direct','lookup',{protocol:'compatible'});
        assert.equal(compatible.status,error);
        assert.deepEqual(compatible.failures,[2,0]);
        assert.deepEqual(calls,['compatible']);
        const malformed = await exercise(scope,'malformed','lookup',{protocol:'compatible'});
        assert.equal(malformed.status,error);
        assert.equal(malformed.audit.steps[0].outcome,'unusable_response');
        assert.deepEqual(malformed.failures,[2,0]);
    }
    const bare = await exercise('admin','bare','greeting',{message:'Explain the number'});
    assert.equal(bare.audit.steps[0].reason,'bare_figure');
    const requested = await exercise('admin','bare','direct',{message:'Give just the number'});
    assert.equal(requested.body.answer,'25');
    assert.deepEqual(requested.failures,[0,0]);
    const truncated = await exercise('support','truncated','direct');
    assert.equal(truncated.status,503);
    assert.equal(truncated.audit.steps[2].reason,'token_limit');
    assert.deepEqual(truncated.failures,[0,1]);
    const outage = await exercise('support','outage','direct',{failures:1});
    assert.equal(outage.status,503);
    assert.deepEqual(outage.failures,[2,0]);
    assert.deepEqual(outage.audit.steps.map(s=>[s.status,s.outcome]),[[503,'http_error'],[503,'http_error']]);
});
