// Only loopback-safe PHP fixtures and intercepted requests. No live tools or uploads.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync} = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const origin = 'https://agent.test';
function view(mode) {
    return execFileSync('php',['-r',String.raw`
        $_SERVER['REQUEST_METHOD']='GET';
        $_SERVER['REQUEST_URI']='/admin/agent';
        $_SERVER['HTTP_HOST']='agent.test';
        require 'app/bootstrap.php';
        $_SESSION['csrf_token']='fixture';
        $_SESSION['user']=['role'=>'admin','email'=>'owner@example.test'];
        $campaignsEnabled=$argv[1]!=='off';
        $settings=['id'=>'app_settings','module_blog'=>(string)(int)$campaignsEnabled,'module_campaigns'=>(string)(int)$campaignsEnabled];
        (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$settings);
        if ($argv[1]==='history') (new App\Services\AgentConversation('admin'))->remember(str_repeat('a',32),'Sample question',['answer'=>'Sample answer']);
        $attachables=[['name'=>'terms','kind'=>'page'],['name'=>'logo.png','kind'=>'image']];
        $modelConfig=['configured'=>true,'model'=>'Demo'];
        $pageTitle='Enterprise Agent';
        $viewFile=app_path('views/admin/agent.php');
        require app_path('views/layouts/admin.php');`,mode],{
        cwd:root,env:{PATH:process.env.PATH,BAPX_TEST_MODE:'1',APP_URL:origin,BAPX_MYSQL_HOST:'127.0.0.1',
            BAPX_MYSQL_PORT:'1',BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'}
    });
}
const pages = {on:view('on'),off:view('off'),history:view('history')};
const therapy = 'Summarise therapy session requests in the last 30 days';
async function verify(browser,width) {
    const page = await browser.newPage({viewport:{width,height:844},hasTouch:width<744,serviceWorkers:'block',reducedMotion:'reduce'});
    page.setDefaultTimeout(6000);
    const sent=[], errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/*',route=>{
        const request=route.request(), url=new URL(request.url());
        if(url.origin!==origin) return route.abort();
        if(url.pathname==='/admin/agent/ask' && request.method()==='POST') {
            const fields=new URLSearchParams(request.postData());
            if(fields.get('_csrf')!=='fixture') errors.push('Missing token');
            const action=fields.get('conversation_action');
            if(action) {
                const turns=action==='history' ? [{question:'Sample question',response:{answer:'Saved answer',
                    response_mode:'model_with_retrieval',sources:['/admin/contact-submissions','/logout']}}] : [];
                sent.push(action);
                return route.fulfill({json:{conversation:'a'.repeat(32),turns}});
            }
            sent.push(fields.get('message'));
            return route.fulfill({status:503,json:{response_mode:'unavailable',error:'Provider unavailable.'}});
        }
        if(request.method()!=='GET') { errors.push('Unexpected mutation'); return route.abort(); }
        if(url.pathname==='/admin/agent') return route.fulfill({contentType:'text/html',body:pages[url.searchParams.get('mode')||'on']});
        const file=path.join(root,url.pathname);
        return url.pathname.startsWith('/assets/') && existsSync(file) ? route.fulfill({path:file}) : route.abort();
    });
    const plus=page.locator('#agent-palette summary'), input=page.locator('#agent-input');
    const panel=page.locator('.agent-palette__panel');
    const focused=el=>el===document.activeElement;
    const enter=async target=>width<744 ? target.tap() : target.press('Enter');
    const layout=async()=>{
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
        const box=await page.locator('#agent-submit').boundingBox();
        assert.ok(box.height>=44 && box.y>580 && box.y+box.height<=844,JSON.stringify(box));
    };
    await page.goto(origin+'/admin/agent');
    await layout();
    assert.ok(await page.locator('#agent-traces-title').isHidden());
    await enter(plus);
    assert.ok(await panel.isVisible());
    await page.keyboard.press('Tab');
    assert.ok(await page.locator('#agent-attach-btn').evaluate(focused));
    await page.keyboard.press('Escape');
    assert.ok(await panel.isHidden() && await plus.evaluate(focused));
    await enter(plus);
    await enter(page.locator('#agent-attach-btn'));
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    assert.equal(await input.inputValue(),'@logo.png ');
    await input.press('Shift+Enter');
    assert.match(await input.inputValue(),/\n/);
    await enter(plus);
    await enter(page.locator('[data-shortcut=therapy]'));
    assert.equal(await input.inputValue(),'@logo.png \n');
    await input.fill('');
    await enter(plus);
    await enter(page.locator('[data-shortcut=therapy]'));
    assert.equal(await input.inputValue(),therapy);
    assert.deepEqual(sent,[]);
    await input.press('Enter');
    const link=page.locator('#agent-messages .agent-therapy-link');
    await link.waitFor();
    assert.equal(await link.getAttribute('href'),'/admin/therapy');
    assert.ok(await input.evaluate(focused));
    await layout();
    await enter(page.locator('#agent-clear'));
    await page.locator('#agent-welcome').waitFor();
    assert.deepEqual(sent,[therapy,'clear']);
    await page.locator('.admin-shortcuts a[href="#agent-traces-title"]').click();
    await page.locator('#agent-traces-title').waitFor();
    assert.ok(await page.locator('.agent-diagnostics').evaluate(el=>el.open));
    await page.goto(origin+'/admin/agent?mode=history');
    await page.getByText('Saved answer',{exact:false}).waitFor();
    assert.ok(await page.locator('#agent-welcome').isHidden());
    assert.equal(await page.locator('.agent-result-links a').getAttribute('href'),'/admin/contact-submissions');
    await page.goto(origin+'/admin/agent?mode=off');
    assert.equal(await page.locator('.agent-suggestion').count(),2);
    assert.equal(await page.locator('[data-shortcut]').count(),2);
    assert.equal(await page.locator('.agent-workflows a[href="/admin/therapy"]').count(),1);
    assert.equal(await page.locator('.agent-workflows a[href="/admin/campaigns"]').count(),0);
    await input.fill(therapy);
    await input.press('Enter');
    await page.locator('.agent-retry').waitFor();
    assert.equal(await link.count(),0);
    assert.deepEqual(sent,[therapy,'clear','history',therapy]);
    assert.deepEqual(errors,[]);
    console.log('Workspace, palette, attachments, failure fallback, new chat, diagnostics, history and module gates passed',width);
    await page.close();
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try { for (const width of [1440,375,390,743,744]) await verify(browser,width); }
    finally { await browser.close(); }
})().catch(error=>{ console.error(error); process.exitCode=1; });
