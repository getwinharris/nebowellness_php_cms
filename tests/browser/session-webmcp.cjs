// Exercise the shipped adapter and real PHP routes. Only registration and stored records are synthetic.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');

const native = process.env.BAPX_NATIVE_WEBMCP === '1';
const root = path.resolve(__dirname,'../..'), origin = 'https://nebo-fixture.test';
const env = {PATH:process.env.PATH, BAPX_TEST_MODE:'1', APP_URL:origin,
    BAPX_MYSQL_HOST:'127.0.0.1', BAPX_MYSQL_PORT:'1', BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'};
const fixture = (name,...args) => execFileSync('php',['tests/fixtures/'+name+'.php', ...args], {cwd:root,env,encoding:'utf8'});
const published = ['published_site_identity','published_consultation_fees','published_practitioners','published_programmes',
    'published_programme_detail','published_programme_form','search_clinic_knowledge','search_articles'];
const reports = ['owner_dashboard_summary','appointment_summary','support_enquiries','campaign_pages','therapy_enquiry_summary'];

async function verify(browser,role,width) {
    const owner = role === 'admin', route = owner ? '/admin/agent' : '/support';
    const html = fixture('a2ui-chat-view',owner?'admin':'support',role);
    const page = await browser.newPage({viewport:{width,height:844},serviceWorkers:'block'});
    const errors = [], requests = [];
    let actor = role;
    page.on('pageerror', error => errors.push(error.message));
    await page.context().addCookies([{name:'session', value:'fixture-session', url:origin}]);
    if (!native) await page.addInitScript(() => {
        window.tools = new Map();
        Object.defineProperty(document,'modelContext',{value:{
            registerTool(tool) { window.tools.set(tool.name,tool); },
            waitForToolsUntil(ready) { window.toolsReady=ready; },
        }});
    });
    await page.route('**/*', async intercepted => {
        const req = intercepted.request(), url = new URL(req.url());
        if (url.origin !== origin) return intercepted.abort();
        if (url.pathname === route) return intercepted.fulfill({contentType:'text/html',body:html});
        if (url.pathname === '/assets/session-webmcp.js') return intercepted.fulfill({path:path.join(root,url.pathname)});
        if (url.pathname !== route+'/ask') return intercepted.abort();
        try {
            assert.equal(req.method(),'POST');
            assert.equal(await req.headerValue('cookie'),'session=fixture-session');
            assert.equal(await req.headerValue('authorization'),null);
            assert.equal(url.search,'');
            const {status,body} = JSON.parse(fixture('public-webmcp','session',url.pathname,actor,req.postData()));
            assert.doesNotMatch(body,/fixture-token|fixture-session|@example\.test|Private appointment|Private question|Private brand/);
            if (actor !== 'admin') assert.doesNotMatch(body,/Private programme|Private profile/);
            requests.push(status);
            return intercepted.fulfill({status,contentType:'application/json',body});
        } catch (error) {
            errors.push(error.message);
            return intercepted.abort();
        }
    });
    try {
        await page.goto(origin+route);
        if (native) {
            await page.waitForFunction(async () => (await document.modelContext?.getTools())?.length > 0, null, {timeout:6000});
        }
        const tools = await page.evaluate(async () => {
            if (!window.tools) return (await document.modelContext.getTools()).map(t=>[t.name,t.annotations?.readOnlyHint]);
            await window.toolsReady;
            return [...window.tools.values()].map(tool => [tool.name,tool.annotations.readOnlyHint]);
        });
        assert.deepEqual(errors,[]);
        assert.deepEqual(requests,[200]);
        const expected = [...published,...(owner ? reports : ['clinic_context'])];
        assert.deepEqual(tools.map(([name])=>name).sort(),expected.sort());
        assert.ok(tools.every(([,readOnly])=>readOnly));
        const call=(name,args={})=>page.evaluate(async ([name,args])=>{
            if (window.tools) return window.tools.get(name).execute(args);
            const api=document.modelContext;
            const tool=(await api.getTools()).find(t=>t.name===name);
            // Chrome 150 accepts serialized arguments. Chrome 155+ accepts the object.
            const input=Number(navigator.userAgent.match(/Chrome\/(\d+)/)?.[1])>=155 ? args : JSON.stringify(args);
            const result=await api.executeTool(tool,input);
            return typeof result==='string'?JSON.parse(result):result;
        },[name,args]);
        const results = {};
        for (const name of expected) {
            const args = name.startsWith('search_') ? {query:'coaching'}
                : ['published_programme_form','published_programme_detail'].includes(name) ? {slug:'coaching'} : {};
            results[name]=await call(name,args);
        }
        assert.equal(results.published_programmes.programmes.length,1);
        assert.equal(results.published_programme_form.url,'/campaigns/coaching#campaign-enquiry');
        assert.equal(results.published_practitioners.practitioners[0].name,'Alex Example');
        assert.equal(await page.locator('#agent-guide').count(),owner?1:0);
        if (owner) {
            await page.locator('#agent-guide').click();
            assert.ok(await page.locator('.agent-guide__content').isVisible());
            assert.match(await page.locator('.agent-guide__content').innerText(),/issue-owner-reports/);
            assert.equal(results.appointment_summary.by_status.completed,1);
            assert.equal(results.support_enquiries.total,1);
            assert.equal(results.campaign_pages.found,2);
        } else {
            const context=results.clinic_context;
            assert.equal(context.signed_in,role==='customer');
            assert.equal(context.account_access,false);
            assert.equal(context.site.pages['therapy requests'],role==='customer'?'/account/therapy':undefined);
        }
        const direct=payload=>page.evaluate(async fields => {
            const result = await fetch(location.pathname+'/ask',{method:'POST',
                body:new URLSearchParams({intent:'webmcp',_csrf:'fixture-token',method:'tools/list',...fields})});
            return result.status;
        },payload);
        assert.equal(await direct({_csrf:'expired'}),419);
        assert.equal(await direct({role:'admin'}),400);
        assert.equal(await direct({method:'tools/call',name:owner?'clinic_context':'appointment_summary',arguments:'{}'}),403);
        if (native) assert.equal(await direct({method:'tools/call',name:'published_programmes',arguments:'{"role":"admin"}'}),422);
        else await assert.rejects(call('published_programmes',{role:'admin'}),/Tool unavailable/);
        assert.equal(requests.at(-1),422);
        if (owner) {
            assert.deepEqual(errors,[]);
            actor='customer';
            await assert.rejects(call('appointment_summary'),/Tool unavailable|Failed to fetch|OperationError|failed|UnknownError/i);
            assert.ok([302,403].includes(requests.at(-1)));
            // Chrome 150 also reports a rejected executeTool callback as a page error.
            if (native && errors.length) assert.equal(errors.shift(),'Tool unavailable. Refresh the page to check access.');
        } else if (role==='customer') {
            actor='guest';
            assert.equal((await call('clinic_context')).signed_in,false);
        }
        assert.deepEqual(errors,[]);
        console.log('PASS session WebMCP',role,width,expected.length,'reads and session checks');
    } finally { await page.close(); }
}

(async () => {
    const browser=await chromium.launch({channel:'chrome',args:native?['--enable-experimental-web-platform-features','--enable-features=WebMCP','--enable-blink-features=WebMCP']:[]});
    try {
        for (const role of ['guest','customer','admin']) {
            for (const width of [375,1440]) await verify(browser,role,width);
        }
    } finally { await browser.close(); }
})().catch(error=>{ console.error(error);process.exitCode=1; });
