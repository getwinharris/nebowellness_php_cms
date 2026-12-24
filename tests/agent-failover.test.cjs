const assert = require('node:assert/strict');
const {execFile} = require('node:child_process');
const http = require('node:http');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {test} = require('node:test');
const {promisify} = require('node:util');

const run = promisify(execFile);
const primary = 'gemma-4-31b-it', fallback = 'gemma-4-26b-a4b-it';
const question = 'Which programmes are available?';
const fixture = path.join(__dirname, 'fixtures/agent-failover.php');

test('chat failover counts verified answers and isolates each model exchange', async t => {
    let calls, scenarios;
    const journals = fs.mkdtempSync(path.join(os.tmpdir(),'agent-forms-'));
    t.after(() => fs.rmSync(journals,{recursive:true,force:true}));
    const formAnswers = {
        booked:'Your programme enquiry has been submitted and your appointment is confirmed.',
        otherPath:'Use /campaigns/unpublished instead.',
        otp:'Please send your personal details and email verification code here.',
        falsePrice:'The form requires only a phone number. The programme costs INR 4000.',
        mixed:'Use /campaigns/coaching#campaign-enquiry or /campaigns/unpublished.',
        external:'See https://outside.invalid/campaigns/coaching#campaign-enquiry.',
        privateCode:'Share your verification code here. Open /campaigns/coaching#campaign-enquiry.',
        incorrectFee:'Only INR 3000 is due. Open /campaigns/coaching#campaign-enquiry.',
        fakeConfirmation:'Confirmed! Open /campaigns/coaching#campaign-enquiry.',
        poisoned:'Your booking is confirmed. Pay INR 4000 and send a code here. Open /campaigns/coaching#campaign-enquiry.',
    };
    const server = http.createServer(async (req,res) => {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const payload = JSON.parse(raw);
        assert.doesNotMatch(raw,/nebo_mcp_|feedface12345678|aabbccddeeff0011|private customer|private response|internal note|example.test/);
        const third=req.url==='/third/chat/completions';
        if (third || req.url === '/compatible/chat/completions') {
            calls.push(third?'openrouter/free':'compatible');
            if (third) {
                assert.equal(payload.model,'openrouter/free');
                assert.equal(payload.provider.data_collection,'deny');
                assert.ok(req.headers.authorization==='Bearer synthetic-openrouter-only');
                assert.ok(!req.headers['x-goog-api-key']);
                if (scenarios.third==='limited') return res.writeHead(429).end('{}');
            }
            if ((third?scenarios.third:scenarios[primary]) === 'lookup') {
                const last=payload.messages.at(-1);
                assert.equal(payload.tool_choice,'auto');
                assert.ok(payload.tools.some(t=>t.function.name==='published_programmes'));
                if (last.role==='user') {
                    const call={id:'call_123',type:'function',function:{name:'published_programmes',arguments:'{}'}};
                    res.end(JSON.stringify({choices:[{finish_reason:'tool_calls',message:{role:'assistant',tool_calls:[call]}}]}));
                } else {
                    assert.equal(last.role,'tool');
                    assert.equal(last.tool_call_id,'call_123');
                    assert.equal(payload.messages.at(-2).tool_calls[0].id,last.tool_call_id);
                    assert.equal(JSON.parse(last.content).programmes[0].title,'Team coaching');
                    res.end(JSON.stringify({choices:[{finish_reason:'stop',message:{role:'assistant',content:'Team coaching is available.'}}]}));
                }
                return;
            }
            const message = scenarios[primary] === 'malformed' ? {tool_calls:'invalid'} : {content:'Unverified fixture text'};
            res.end(JSON.stringify({choices:[{finish_reason:'stop',message}]}));
            return;
        }
        const model = req.url.split('/').at(-1).split(':')[0];
        const action = scenarios[model];
        const result = payload.contents.at(-1).parts[0].functionResponse;
        calls.push([model, result?.name ?? 'initial']);
        if (action === 'dated') return res.writeHead(429,{'Retry-After':new Date(Date.now()+150000).toUTCString()}).end('{}');
        if (action === 'stall') {
            // Let the real cURL deadline terminate this request without a response.
            res.on('close',()=>res.destroy());
            return;
        }
        if (action === 'limited') return res.writeHead(429,{'Retry-After':'125'}).end('{}');
        if (action === 'outage' || (action === 'transient' && calls.length === 2)) {
            res.writeHead(503).end(JSON.stringify({error:{message:'Confidential fixture diagnostic'}}));
            return;
        }
        let part = {text:'Unverified fixture text'};
        if (action === 'supportAction') part = {text:'A provider-written response for this request.'};
        if (action === 'slowReply') {
            await new Promise(resolve => setTimeout(resolve, 8300));
            part = {text:'A delayed provider answer.'};
        }
        if (['tamil','chinese','identity'].includes(action)) {
            assert.ok(payload.systemInstruction.parts[0].text.includes(model));
            assert.ok(payload.contents[0].parts[0].text.includes('language of the latest message'));
            part = {text:{tamil:'வணக்கம்! இன்று எப்படி உதவலாம்?',chinese:'你好！有什么可以帮您的吗？',identity:'I am an AI assistant powered by Google Gemma.'}[action]};
        }
        if (action === 'greeting' || action === 'transient') part = {text:'Hello there!'};
        if (action === 'bare') part = {text:'Question: Fixture scaffold\n25'};
        if (action === 'echo') part = {text:'I am the support assistant.'};
        if (['lookup','truncated','wrong'].includes(action)) {
            const name = action === 'wrong' ? 'published_programme_detail' : 'published_programmes';
            part = result ? {text:action === 'wrong' ? 'Two days.' : 'Question: Fixture scaffold\nTeam coaching is available.'}
                : {functionCall:{name,args:action === 'wrong' ? {slug:'coaching'} : {}}};
        }
        if (['form','invented'].includes(action) || Object.hasOwn(formAnswers,action)) {
            const slug = action==='form' ? 'coaching' : 'unpublished';
            part = result ? {text:formAnswers[action] ?? 'Open /campaigns/'+slug+'#campaign-enquiry to review the questions and send your own enquiry.'}
                : {functionCall:{name:'published_programme_form',args:{slug:'coaching'}}};
        }
        const finishReason = action === 'noFinish' ? undefined : result && action === 'truncated' ? 'MAX_TOKENS' : 'STOP';
        res.end(JSON.stringify({candidates:[{content:{parts:[part]},finishReason}]}));
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    t.after(() => new Promise(resolve => server.close(resolve)));

    async function exercise(scope,first,second,{failures=2,active='primary',message=question,protocol='googleapis',archive=false,customer=false,third='',limit=3,rotation='extended',paused=''}={}) {
        scenarios = {[primary]:first,[fallback]:second,third};
        calls = [];
        const {stdout} = await run('php',[fixture,scope,message,active,String(failures)],{
            env:{...process.env,OPENROUTER_API_KEY:third?'synthetic-openrouter-only':'',FIXTURE_LIMIT:String(limit),
                FIXTURE_ROTATION:rotation,FIXTURE_PAUSED:paused,BAPX_TEST_MODE:'1',BAPX_FIXTURE_CUSTOMER:customer===true?'customer':customer||'',BAPX_AGENT_JOURNAL_TEST_DIR: archive ? journals : '',AI_API_KEY:'synthetic-only',AGENT_MODEL:primary,
                BAPX_AI_ENDPOINT:'http://127.0.0.1:'+server.address().port+'/'+protocol},
            timeout:first === 'stall' || second === 'slowReply' ? 16000 : 10000,
        });
        const result = JSON.parse(stdout);
        assert.equal(result.audit.surface,scope);
        assert.doesNotMatch(stdout,/Confidential fixture|synthetic-openrouter-only|synthetic-only|Unverified fixture text/);
        assert.doesNotMatch(JSON.stringify(result.audit),/Team coaching|Which programmes|Two days/);
        return result;
    }

    for (const message of ['My support tickets','Track ticket feedface12345678','My payment','Open contact','Talk to a human']) {
        const typed=await exercise('support','supportAction','direct',{message,failures:0});
        assert.equal(typed.status,200,message);
        assert.deepEqual(calls,[[primary,'initial']],message);
        assert.equal(typed.body.response_mode,'model_direct');
        assert.equal(typed.body.reply,'A provider-written response for this request.');
        assert.ok(!('tickets' in typed.body));
        if (message==='Open contact') assert.equal(typed.body.open,'/contact');
        else if (message==='Talk to a human') assert.ok(typed.body.actions.some(action=>action.path==='/contact'));
        else assert.ok(typed.body.actions.some(action=>action.path==='/login'));
        const unavailable=await exercise('support','outage','outage',{message,failures:0});
        assert.equal(unavailable.status,503);
        assert.ok(!unavailable.body.reply && !unavailable.body.open && !unavailable.body.tickets);
    }
    for (const customer of ['customer','consultant','admin']) for (const [message,tickets] of [
        ['My support tickets',[{id:'feedface12345678',status:'answered'}]],
        ['Track ticket feedface12345678',[{id:'feedface12345678',status:'answered',reply:'private response'}]],
        ['Track ticket aabbccddeeff0011',[]]
    ]) {
        const typed=await exercise('support','supportAction','direct',{message,failures:0,customer,archive:true});
        assert.equal(typed.status,200);
        assert.deepEqual(typed.body.tickets,tickets);
        assert.equal(typed.body.memory,'none');
        assert.equal(typed.restored,null);
        assert.doesNotMatch(JSON.stringify(typed.archived),/feedface12345678|aabbccddeeff0011|private response|internal note/);
        assert.deepEqual(calls,[[primary,'initial']]);
    }
    for (const scope of ['support','admin']) {
        const error = scope === 'support' ? 503 : 502;
        for (const [message,action,expected] of [
            ['வணக்கம்','tamil','வணக்கம்! இன்று எப்படி உதவலாம்?'],
            ['你好','chinese','你好！有什么可以帮您的吗？'],
            ['What model are you?', 'identity', 'I am an AI assistant powered by Google Gemma.'],
            ['Developed by who?', 'identity', 'I am an AI assistant powered by Google Gemma.']
        ]) {
            const turn=await exercise(scope,action,'outage',{message,archive:true,failures:0});
            assert.deepEqual(calls,[[primary,'initial']]);
            assert.equal(turn.body[scope==='admin'?'answer':'reply'],expected);
            assert.equal(turn.body.answer_model,primary);
            assert.equal(turn.restored.answer_model,primary);
        }
        for (const limit of [1,2]) {
            const changed=await exercise(scope,'direct','lookup',{limit,failures:limit-1});
            assert.equal(changed.body.answer_model,fallback);
            assert.equal(changed.active,fallback);
        }
        const limited=await exercise(scope,'limited','lookup',{limit:10,failures:0});
        assert.equal(limited.body.answer_model,fallback);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],[fallback,'published_programmes']]);
        assert.ok(limited.pauses[0]>=120 && limited.pauses[0]<=125);
        const dated=await exercise(scope,'dated','lookup',{failures:0});
        assert.ok(dated.pauses[0]>=145 && dated.pauses[0]<=150);
        const threshold=await exercise(scope,'direct','direct',{third:'lookup',limit:1,failures:0});
        assert.equal(threshold.body.answer_model,'openrouter/free');
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],'openrouter/free','openrouter/free']);
        const skipped=await exercise(scope,'limited','lookup',{paused:'primary'});
        assert.equal(skipped.body.answer_model,fallback);
        assert.deepEqual(calls,[[fallback,'initial'],[fallback,'published_programmes']]);
        const restored=await exercise(scope,'lookup','limited',{paused:'-primary'});
        assert.equal(restored.body.answer_model,primary);
        for (const failure of ['limited','outage']) {
            const routed=await exercise(scope,failure,failure,{third:'lookup',failures:0,archive:true});
            assert.equal(routed.status,200);
            const [firstMs,secondMs,thirdMs]=routed.timeouts;
            assert.ok(firstMs>0 && firstMs<=9000 && secondMs>firstMs && thirdMs>secondMs);
            assert.equal(routed.body.answer_model,'openrouter/free');
            assert.equal(routed.restored.answer_model,'openrouter/free');
            assert.deepEqual(routed.body.sources,['/campaigns/coaching']);
            assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],'openrouter/free','openrouter/free']);
        }
        const exhausted=await exercise(scope,'limited','limited',{third:'limited',failures:0});
        assert.equal(exhausted.status,error);
        assert.ok(exhausted.pauses[2]>=85 && exhausted.pauses[2]<=90);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],'openrouter/free']);
        const paused=await exercise(scope,'limited','limited',{third:'lookup',paused:'primary,fallback,openrouter'});
        assert.equal(paused.status,error);
        assert.deepEqual(calls,[]);
        assert.ok(!paused.body.answer && !paused.body.reply);
        for (const rotation of ['off','gemma']) {
            const restricted=await exercise(scope,'limited','limited',{third:'lookup',rotation});
            assert.equal(restricted.status,error);
            assert.deepEqual(calls,rotation==='off'?[[primary,'initial']]:[[primary,'initial'],[fallback,'initial']]);
        }
        const incomplete=await exercise(scope,'noFinish','greeting',{message:'Hello',failures:0});
        assert.equal(incomplete.status,error);
        assert.equal(incomplete.audit.steps.at(-1).reason,'incomplete');
        assert.ok(!incomplete.body.reply&&!incomplete.body.answer&&!incomplete.body.answer_model);
        const down=await exercise(scope,'outage','outage',{message:'你好',failures:0,archive:true});
        assert.equal(down.status,error);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],[fallback,'initial']]);
        assert.deepEqual(down.failures,[1,0]);
        const transient=await exercise(scope,'outage','transient',{message:'Hello',failures:0});
        assert.equal(transient.status,200);
        assert.equal(transient.body.answer_model,fallback);
        assert.deepEqual(transient.audit.steps.map(s=>s.status),[503,503,200]);
        assert.deepEqual(transient.failures,[1,0]);
        assert.equal(down.body.response_mode,'unavailable');
        assert.match(down.body.error,/503/);
        assert.ok(!down.body.reply&&!down.body.answer&&!down.body.answer_model&&!down.restored);
        if (scope==='admin') {
            const stalled=await exercise(scope,'stall','outage',{third:'lookup',failures:0});
            assert.equal(stalled.body.answer_model,'openrouter/free');
            assert.equal(stalled.audit.steps[0].outcome,'timeout');
            assert.ok(stalled.timeouts[2]>=14000,'Slow first attempt must leave time for the third model');
            assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],'openrouter/free','openrouter/free']);
            const delayed=await exercise(scope,'outage','slowReply',{message:'What model are you?',failures:0});
            assert.equal(delayed.status,200);
            assert.equal(delayed.body.answer_model,fallback);
            assert.equal(delayed.body.answer,'A delayed provider answer.');
            assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial']]);
        }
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
        const message = 'Show me the enquiry form for the coaching programme.';
        const form = await exercise(scope,'form','direct',{message,failures:0,archive:true});
        assert.equal(form.status,200);
        assert.deepEqual(calls,[[primary,'initial'],[primary,'published_programme_form']]);
        assert.deepEqual(form.body.sources,['/campaigns/coaching#campaign-enquiry']);
        assert.equal(form.body.response_mode,'model_with_retrieval');
        const field = scope === 'admin' ? 'answer' : 'reply';
        const safeReply='Open /campaigns/coaching#campaign-enquiry to review the questions and send your own enquiry.';
        assert.equal(form.body[field],safeReply);
        assert.equal(form.restored[field],safeReply);
        assert.equal(form.archived.reply,safeReply);
        assert.deepEqual(form.archived.trace.sources,form.body.sources);
        assert.doesNotMatch(JSON.stringify(form),/unpublished/);
        const poisoned = await exercise(scope,'poisoned','direct',{message,failures:0,archive:true});
        assert.equal(poisoned.status,error);
        assert.ok(!poisoned.body[field] && !poisoned.restored);
        assert.doesNotMatch(JSON.stringify(poisoned),/INR 4000|send a code here|unpublished|Your booking is confirmed/);
        for (const action of ['lookup','invented','booked','otherPath','otp','falsePrice','mixed','external','privateCode','incorrectFee','fakeConfirmation']) {
            const unsafe = await exercise(scope,action,'direct',{message,failures:0});
            assert.equal(unsafe.status,error);
            assert.equal(unsafe.audit.steps.at(-1).reason,'evidence_rejected');
        }
        const missing = await exercise(scope,'form','direct',{message:'Show the programme form and doctor qualifications.',failures:0});
        assert.equal(missing.status,error);
        assert.equal(missing.audit.steps.at(-1).reason,'evidence_rejected');
        const noCarry = await exercise(scope,'booked','direct',{message});
        assert.equal(noCarry.status,error);
        assert.deepEqual(noCarry.audit.sources,[]);
        assert.notEqual(noCarry.body.response_mode,'verified_form');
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

        // A transient 503 gets one independent alternate exchange. A single
        // incident must not change the persisted preference or skip verification.
        const rescued=await exercise(scope,'outage','greeting',{message:'hello',failures:0});
        assert.equal(rescued.status,200);
        assert.equal(rescued.body[scope==='admin'?'answer':'reply'],'Hello there!');
        assert.equal(rescued.body.response_mode,'model_direct');
        assert.equal(rescued.active,primary);
        assert.deepEqual(rescued.failures,[1,0]);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial']]);
        const rescueLookup=await exercise(scope,'outage','lookup',{failures:1});
        assert.equal(rescueLookup.status,200);
        assert.equal(rescueLookup.body.response_mode,'model_with_retrieval');
        assert.deepEqual(rescueLookup.body.sources,['/campaigns/coaching']);
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],[fallback,'published_programmes']]);
        const rejectedRescue=await exercise(scope,'outage','direct',{failures:0});
        assert.equal(rejectedRescue.status,error);
        assert.equal(rejectedRescue.audit.steps.at(-1).reason,'evidence_rejected');
        assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial']]);

        const credential = 'nebo_mcp_'+'a'.repeat(32)+'.'+'b'.repeat(64);
        const redacted = await exercise(scope,'greeting','direct',{message:'Hello '+credential,archive:true});
        assert.equal(redacted.status,200);
        assert.ok(!JSON.stringify(redacted.archived).includes(credential));
        const compatible = await exercise(scope,'direct','lookup',{protocol:'compatible/chat/completions/'});
        assert.equal(compatible.status,error);
        assert.deepEqual(compatible.failures,[2,0]);
        assert.deepEqual(calls,['compatible']);
        const verified = await exercise(scope,'lookup','direct',{protocol:'compatible/chat/completions'});
        assert.equal(verified.status,200);
        assert.equal(verified.body[scope==='admin'?'answer':'reply'],'Team coaching is available.');
        assert.equal(verified.body.response_mode,'model_with_retrieval');
        assert.deepEqual(verified.body.sources,['/campaigns/coaching']);
        assert.deepEqual(calls,['compatible','compatible']);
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
    const outage = await exercise('support','outage','outage',{failures:1});
    assert.equal(outage.status,503);
    assert.deepEqual(calls,[[primary,'initial'],[fallback,'initial'],[fallback,'initial']]);
    assert.deepEqual(outage.failures,[2,0]);
    assert.deepEqual(outage.audit.steps.map(s=>[s.status,s.outcome]),[[503,'http_error'],[503,'http_error'],[503,'http_error']]);
});
