// Only synthetic admin sessions and intercepted GET requests. Never contact a database or provider.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync} = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../..');
const origin = 'https://fixture.test';
const env = {PATH:process.env.PATH, BAPX_TEST_MODE:'1', APP_URL:origin,
    BAPX_MYSQL_HOST:'127.0.0.1', BAPX_MYSQL_PORT:'1', BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'};
const routes = require('../../docs/project-index.json').routes.filter(row=>
    row.method==='GET' && /^\/admin(?:\/[a-z-]+)?$/.test(row.path)).map(row=>row.path).sort();
const cache = new Map();
function render(uri) {
    if (cache.has(uri)) return cache.get(uri);
    const flags = ['-d','allow_url_fopen=0','-d','disable_functions=curl_exec,mail'];
    // The populated appointment view checks the real table and shortcut layout. Other routes
    // use the same owner frame with an empty body to test routing independently of page data.
    const args = uri==='/admin/appointments' ? ['tests/fixtures/admin-secondary.php',uri] :
        ['-r',String.raw`
            $_SERVER['REQUEST_METHOD']='GET';
            $_SERVER['REQUEST_URI']=$argv[1];
            $_SERVER['HTTP_HOST']='fixture.test';
            require 'app/bootstrap.php';
            $_SESSION['user']=['role'=>'admin','email'=>'owner@example.test'];
            $_SESSION['csrf_token']='fixture';
            $enabled=str_contains($argv[1],'off=1')?'0':'1';
            $settings=['id'=>'app_settings','module_blog'=>$enabled,'module_campaigns'=>$enabled];
            (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$settings);
            $items=[];$collection='appointments';$pageTitle=$title='Fixture';
            $viewFile=app_path('views/admin/list.php');
            if (parse_url($argv[1],PHP_URL_PATH)==='/admin/agent') {
                $modelConfig=['configured'=>true,'model'=>'Fixture'];
                $viewFile=app_path('views/admin/agent.php');
            }
            require app_path('views/layouts/admin.php');`,uri];
    const html=execFileSync('php',[...flags,...args],{cwd:root,env});
    cache.set(uri,html);
    return html;
}
async function check(browser,width,javaScriptEnabled=true) {
    const mobile=width<=768;
    const page=await browser.newPage({viewport:{width,height:844},hasTouch:mobile,
        javaScriptEnabled,serviceWorkers:'block',reducedMotion:'reduce'});
    page.setDefaultTimeout(5000);
    const errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    await page.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.origin!==origin || request.method()!=='GET') return route.abort();
        if(request.resourceType()==='document') return route.fulfill({contentType:'text/html',body:render(url.pathname+url.search)});
        const file=path.join(root,url.pathname);
        return url.pathname.startsWith('/assets/') && existsSync(file) ? route.fulfill({path:file}) : route.abort();
    });
    const side=page.locator('#admin-sidebar'), toggle=page.locator('#sidebarToggle');
    const current=side.locator('[aria-current=page]');
    const focus=el=>el===document.activeElement;
    const open=async()=>{
        if(!mobile) return;
        if(javaScriptEnabled) await toggle.tap();
        else await page.locator('.admin-nav-fallback').tap();
        await side.waitFor();
    };
    await page.goto(origin+'/admin/appointments');
    assert.equal(await toggle.isVisible(),mobile&&javaScriptEnabled);
    assert.equal(await page.locator('.admin-nav-fallback').isVisible(),mobile&&!javaScriptEnabled);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
    const top=await page.locator('.admin-topbar').boundingBox();
    assert.equal(Math.round(top.width+top.x),width);
    if(mobile) assert.equal(top.x,0);
    await open();
    assert.equal(await current.count(),1);
    assert.equal(await current.getAttribute('href'),'/admin/appointments');
    assert.equal(await side.locator('details[open]').count(),1);
    assert.ok(await current.isVisible());
    const links=await side.locator('#admin-nav a').evaluateAll(els=>els.map(el=>el.getAttribute('href')));
    assert.deepEqual(links.filter(link=>!link.includes('#')).sort(),routes);
    assert.deepEqual(links.slice(0,3),['/admin','/admin/agent','/admin/agent#agent-traces-title']);
    const analytics=side.locator('details:has(#menu-analytics) summary');
    await analytics.press('Enter');
    assert.ok(await side.locator('#menu-analytics a[href="/admin/pagespeed"]').isVisible());
    await analytics.press('Space');
    assert.ok(await side.locator('#menu-analytics a[href="/admin/pagespeed"]').isHidden());
    assert.ok(await analytics.evaluate(focus));
    if (!javaScriptEnabled) {
        await side.locator('[data-admin-menu-close]').tap();
        assert.ok(await side.isHidden());
        await page.close();
        console.log('Native navigation passed',width);
        return;
    }
    if(mobile) {
        assert.ok(await page.locator('#main-content').evaluate(el=>el.inert));
        await side.locator('[data-admin-menu-close]').press('Shift+Tab');
        assert.ok(await side.locator('a[href="/logout"]').evaluate(focus));
        await page.keyboard.press('Tab');
        assert.ok(await side.locator('[data-admin-menu-close]').evaluate(focus));
        await page.keyboard.press('Escape');
        assert.ok(await toggle.evaluate(focus));
        assert.ok(!await page.locator('#main-content').evaluate(el=>el.inert));
    }
    const finder=page.locator('[data-page-finder]');
    await finder.click();
    const search=page.locator('.page-finder__input');
    assert.ok(await search.evaluate(focus));
    await search.fill('  SeSsIoNs  ');
    const results=page.locator('.page-finder__results a:visible');
    assert.equal(await results.first().textContent(),'Sessions');
    await search.press('ArrowDown');
    assert.ok(await results.first().evaluate(focus));
    await search.focus();
    await search.press('Enter');
    await page.waitForURL(origin+'/admin/appointments');
    await finder.click();
    await search.fill('agent   sessions');
    assert.equal(await results.first().textContent(),'Agent sessions');
    await search.fill('recent runs');
    assert.equal(await page.locator('.page-finder__results a:visible').count(),1);
    await search.press('Enter');
    await page.locator('#agent-traces-title').waitFor();
    assert.ok(await page.locator('.agent-diagnostics').evaluate(el=>el.open));
    await open();
    assert.equal(await current.getAttribute('href'),'/admin/agent');
    if (mobile) {
        await side.locator('#menu-agents a[href*="#agent-traces-title"]').tap();
        assert.ok(await side.isHidden());
        assert.ok(!await page.locator('#main-content').evaluate(el=>el.inert));
    }
    if(width===1440) {
        for(const route of routes) {
            await page.goto(origin+route+'?filter=example');
            assert.equal(await current.count(),1,route);
            assert.equal(await current.getAttribute('href'),route);
            assert.ok(await current.isVisible(),route);
            assert.ok((await current.boundingBox()).y<800,route);
        }
    }
    if (!mobile) {
        await page.setViewportSize({width,height:667});
        await page.goto(origin+'/admin/integrations');
        const selected=await current.boundingBox();
        assert.ok(selected.y+selected.height<=667);
        assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
    }
    await page.goto(origin+'/admin/customers?off=1');
    await open();
    assert.deepEqual(await side.locator('#menu-content a').evaluateAll(els=>els.map(el=>el.pathname)),['/admin/pages','/admin/media']);
    if (mobile) await page.keyboard.press('Escape');
    await finder.click();
    assert.equal(await page.locator('.page-finder__results a[href$="/blog"],.page-finder__results a[href$="/campaigns"]').count(),0);
    await page.keyboard.press('Escape');
    if(width===768) {
        for (let cycle=0;cycle<4;cycle++) {
            if (cycle%2===0) await open();
            await page.setViewportSize({width:769,height:844});
            await page.waitForFunction(()=>!document.querySelector('#admin-sidebar').inert && !document.querySelector('#main-content').inert);
            assert.ok(await current.isVisible());
            assert.ok(await current.evaluate(focus));
            await page.setViewportSize({width:768,height:844});
            await page.waitForFunction(()=>document.querySelector('#admin-sidebar').inert);
            assert.ok(await toggle.evaluate(focus));
        }
        await finder.focus();
        for (const width of [769,768]) {
            await page.setViewportSize({width,height:844});
            await page.waitForFunction(mobile=>document.querySelector('#admin-sidebar').inert===mobile, width===768);
            assert.ok(await finder.evaluate(focus));
        }
    }
    assert.deepEqual(errors,[]);
    await page.close();
    console.log('Navigation, finder, module gates and focus passed',width);
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try {
        for(const width of [375,390,768,769,1440]) await check(browser,width);
        await check(browser,375,false);
    } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1});
