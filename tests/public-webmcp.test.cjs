const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const {join} = require('node:path');

const source = readFileSync(join(__dirname, '../assets/public-webmcp.js'), 'utf8');
const origin = 'https://practice.test';
const programmes = '/api/v1/public/programmes';
const detail = programmes + '/{slug}';
const form = detail + '/form';

function operation(name, slug = false) {
    return {get: {operationId: name, 'x-webmcp': {
        name, description: 'Read published information.',
        inputSchema: {type: 'object', properties: slug ? {slug: {type:'string'}} : {},
            required: slug ? ['slug'] : [], additionalProperties: false},
        outputSchema: {type: 'object', properties: {published: {type:'boolean'}},
            required: ['published'], additionalProperties: false},
    }}};
}

async function site(paths, {supported = true, secure = true, embedded = false, reply} = {}) {
    const tools = new Map(), requests = [];
    let ready;
    const document = supported ? {modelContext: {
        registerTool(tool) { tools.set(tool.name, tool); },
        waitForToolsUntil(promise) { ready = promise; },
    }} : {};
    const window = {isSecureContext: secure};
    window.top = embedded ? {} : window;
    async function fetch(url, options) {
        assert.equal(url.origin, origin);
        assert.equal(options.method, 'GET');
        assert.equal(options.credentials, 'omit');
        assert.equal(options.mode, 'same-origin');
        assert.equal(options.referrerPolicy, 'no-referrer');
        assert.equal(options.redirect, 'error');
        assert.equal(options.cache, 'no-store');
        assert.deepEqual(Object.keys(options.headers), ['Accept']);
        requests.push(url.pathname + url.search);
        if (url.pathname === '/openapi.json') return Response.json({paths});
        return reply ? reply(options,url) : Response.json({published:true});
    }
    runInNewContext(source, {window, document, location:{origin}, URL, AbortSignal, fetch});
    await ready;
    return {tools, requests};
}

test('WebMCP projects only enabled, matched public GET schemas and shares their results', async () => {
    const {tools, requests} = await site({
        [programmes]: operation('published_programmes'),
        [detail]: operation('published_programme_detail', true),
        [form]: operation('published_programme_form', true),
        '/api/v1/public/practitioners': operation('published_practitioners'),
        '/api/v1/public/consultation-fees': operation('published_consultation_fees'),
        '/mcp': operation('owner_dashboard_summary'),
        '/api/v1/public/write': operation('submit_booking'),
    });
    assert.equal(tools.size, 5);
    assert.equal(tools.has('submit_booking'), false);
    assert.equal(tools.has('owner_dashboard_summary'), false);
    assert.deepEqual(requests, ['/openapi.json']);
    for (const [name, tool] of tools) {
        assert.equal(tool.annotations.readOnlyHint, true);
        assert.deepEqual(await tool.execute(tool.inputSchema.required.length ? {slug:'first-visit'} : {}), {published:true});
        assert.ok(name.startsWith('published_'));
    }
    assert.deepEqual(requests.slice(1), [programmes, programmes+'/first-visit', programmes+'/first-visit/form',
        '/api/v1/public/practitioners','/api/v1/public/consultation-fees']);
});

test('WebMCP never forwards authority, alternate paths or arbitrary arguments', async () => {
    const {tools, requests} = await site({
        [programmes]: operation('published_programmes'),
        [form]: operation('published_programme_form', true),
    });
    const read = tools.get('published_programme_form');
    for (const input of [null, [], {}, {slug:'../admin'}, {slug:'a/b'}, {slug:'a?person=x'}, {slug:'a'.repeat(121)},
        {slug:'a',user_id:'private'}, {slug:'a',token:'other'}, {slug:['a']}, {slug:'a%2Fsecret'}]) {
        await assert.rejects(read.execute(input), /Invalid public/);
    }
    await assert.rejects(tools.get('published_programmes').execute({scope:'admin'}), /Invalid public/);
    assert.deepEqual(requests, ['/openapi.json']);
});

test('WebMCP ignores unavailable APIs, missing operations, malformed schemas and mismatched names', async () => {
    for (const options of [{supported:false}, {secure:false}, {embedded:true}]) {
        assert.deepEqual((await site({}, options)).requests, []);
    }
    const bad = operation('published_programmes');
    bad.get.operationId = 'owner_dashboard_summary';
    const wrong = operation('published_programme_detail', true);
    wrong.get['x-webmcp'].name = 'clinic_context';
    const disabled = await site({[programmes]:bad, [detail]:wrong, [form]:operation('published_programme_form')});
    assert.equal(disabled.tools.size, 0);
    const {tools} = await site({'/api/v1/public/practitioners':operation('published_practitioners')});
    assert.deepEqual([...tools.keys()], ['published_practitioners']);
});

test('WebMCP fails safely when a programme becomes unavailable or returns unexpected data', async () => {
    for (const reply of [()=>Response.json({error:'private failure'}, {status:404}), ()=>new Response('internal details'),
        ()=>Response.json({published:true, owner:'private'}), ()=>Response.json([])]) {
        const {tools} = await site({[programmes]:operation('published_programmes')}, {reply});
        await assert.rejects(tools.get('published_programmes').execute({}), /^Error: Published information/);
    }
});

test('WebMCP uses real public schemas and agrees with scoped MCP, guest, customer and admin reads', async () => {
    const {execFileSync} = require('node:child_process');
    const data = execFileSync('php', [join(__dirname,'fixtures/public-webmcp.php')], {
        encoding:'utf8', env:{...process.env, BAPX_TEST_MODE:'1', APP_URL:origin},
    });
    const {paths, results} = JSON.parse(data);
    const {tools} = await site(paths, {reply: (_,url) => {
        const path = url.pathname.replace('/coaching','/{slug}');
        return Response.json(results[paths[path].get.operationId]);
    }});
    assert.deepEqual([...tools.keys()].sort(), Object.keys(results).sort());
    for (const [name, tool] of tools) {
        const args = name.startsWith('search_') ? {query:'coaching'} : tool.inputSchema.required.length ? {slug:'coaching'} : {};
        assert.deepEqual(await tool.execute(args), results[name]);
    }
    assert.equal(results.published_programmes.programmes[0].title,'Team coaching');
    assert.equal(results.published_consultation_fees.fees[0].amount_minor,50000);
    assert.equal(results.published_programme_form.url,'/campaigns/coaching#campaign-enquiry');
    assert.equal(results.published_programme_form.programme_fee_paise,2150);
    assert.equal(results.published_practitioners.practitioners[0].name,'Alex Example');
    assert.doesNotMatch(data,/Private profile|Private programme|private@example\.test|nebo_mcp_/);
});
