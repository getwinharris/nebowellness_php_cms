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
    // Render real appointments, dashboard, agent and activity views. Other destinations
    // exercise the real owner shell with an empty list, not their handlers or business data.
    const args = uri==='/admin/appointments' ? ['tests/fixtures/admin-secondary.php',uri] :
        ['-r',String.raw`
            $_SERVER['REQUEST_METHOD']='GET';
            $_SERVER['REQUEST_URI']=$argv[1];
            $_SERVER['HTTP_HOST']='fixture.test';
            require 'app/bootstrap.php';
            $_SESSION['user']=['role'=>'admin','email'=>'owner@example.test'];
            $_SESSION['csrf_token']='fixture';
            parse_str(parse_url($argv[1],PHP_URL_QUERY)??'', $flags);
            $settings=['id'=>'app_settings','module_blog'=>$flags['blog']??'1','module_campaigns'=>$flags['campaigns']??'1'];
            (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$settings);
            $items=[];$collection='appointments';$pageTitle=$title='Fixture';
            $viewFile=app_path('views/admin/list.php');
            if (parse_url($argv[1],PHP_URL_PATH)==='/admin') {
                $business=App\Services\BusinessDashboardService::summarise([],[],[],0,time(),7)
                    + ['days'=>7,'start'=>time()-6*86400,'now'=>time(),'blog'=>false];
                $business['traffic']=['daily'=>[20261220=>12,20261221=>34,20261222=>19], 'campaigns'=>[
                    ['title'=>'Individual coaching and mentoring','slug'=>'coaching','views'=>32,'clicks'=>5,'enquiries'=>2]]];
                $views=['state'=>'deferred','value'=>'—','note'=>'Load GA4 views'];
                $viewFile=app_path('views/admin/dashboard.php');
            }
            if (parse_url($argv[1],PHP_URL_PATH)==='/admin/agent') {
                $modelConfig=['configured'=>true,'model'=>'Fixture'];
                $viewFile=app_path('views/admin/agent.php');
            }
            if (parse_url($argv[1],PHP_URL_PATH)==='/admin/agent-activity') {
                $modelConfig=['configured'=>true,'model'=>'Fixture'];
                $viewFile=app_path('views/admin/agent-activity.php');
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
        if (url.pathname==='/admin' && url.searchParams.get('views')==='1' && request.headers().accept==='application/json') {
            return route.fulfill({json:{state:'connected',value:'1,234',note:'GA4 fixture',totals:{Views:1234,'Active users':152,Sessions:213}}});
        }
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
    if(javaScriptEnabled && width===1440){
        const card=page.locator('main .admin-card').first();
        const table=card.locator('table');
        await page.mouse.move(1,1);
        const before=await table.boundingBox();
        const border=()=>card.evaluate(el=>getComputedStyle(el).borderTopColor);
        const resting=await border();
        await card.locator('h2').hover();
        assert.notEqual(await border(),resting);
        assert.deepEqual(await table.boundingBox(),before,'feedback must not shift a table');
        await page.mouse.move(1,1);
        assert.equal(await border(),resting);
    }
    await open();
    assert.equal(await current.count(),1);
    if (javaScriptEnabled && (width === 1440 || width === 375)) {
        await require('./pointer-feedback.cjs')(page, current, mobile);
    }
    assert.equal(await current.getAttribute('href'),'/admin/appointments');
    assert.equal(await side.locator('details[open]').count(),1);
    assert.ok(await current.isVisible());
    const links=await side.locator('#admin-nav a').evaluateAll(els=>els.map(el=>el.getAttribute('href')));
    assert.deepEqual(links.filter(link=>!link.includes('#')).sort(),routes);
    assert.deepEqual(links.slice(0,3),['/admin','/admin/agent','/admin/agent-activity']);
    const groups=side.locator('#admin-nav details');
    assert.deepEqual(await groups.locator('summary').evaluateAll(els=>els.map(el=>el.textContent.trim())),
        ['Agent activity','Enquiries','Communications','Services','Analytics','Content','Appearance','Settings']);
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
    const results=page.locator('.page-finder__results a:visible');
    const destinations=()=>results.evaluateAll(els=>els.map(el=>el.pathname+el.hash));
    assert.deepEqual(await destinations(),links);
    await search.fill('unknown module 404');
    assert.equal(await results.count(),0);
    assert.equal(await page.locator('.page-finder__status').textContent(),'No matching destinations.');
    await search.press('Enter');
    assert.ok(await search.evaluate(focus));
    await search.fill('  SeSsIoNs  ');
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
    assert.ok(await page.locator('#agent-traces-title').evaluate(focus));
    await open();
    assert.equal(await current.getAttribute('href'),'/admin/agent-activity');
    if (mobile) {
        await side.locator('#menu-agents a[href*="#agent-traces-title"]').tap();
        assert.ok(await side.isHidden());
        assert.ok(!await page.locator('#main-content').evaluate(el=>el.inert));
    }
    if(width===375 || width===1440) {
        // Cross documents by activating each link. A URL inventory alone misses dead
        // disclosures, intercepted clicks and a drawer left open on fragment navigation.
        const activate=link=>mobile ? link.tap() : link.click();
        const opened=new Set();
        await open();
        for (const href of links) {
            const link=side.locator(`#admin-nav a[href="${href}"]`);
            const group=groups.filter({has:page.locator(`a[href="${href}"]`)});
            if (await group.count()) {
                const summary=group.locator('summary');
                const label=(await summary.textContent()).trim();
                if (!opened.has(label)) {
                    if (await group.evaluate(el=>el.open)) await activate(summary);
                    assert.ok(await link.isHidden(),href);
                    await activate(summary);
                    opened.add(label);
                }
            }
            assert.ok(await link.isVisible(),href);
            await activate(link);
            await page.waitForURL(origin+href);
            assert.equal(await current.count(),1,href);
            assert.equal(await current.getAttribute('href'),href.split('#')[0],href);
            assert.ok(!await page.locator('#main-content').evaluate(el=>el.inert),href);
            if (mobile) {
                assert.ok(await side.isHidden(),href);
                assert.equal(await toggle.getAttribute('aria-expanded'),'false',href);
            }
            if (href==='/admin') {
                const views=page.locator('[data-dashboard-views]');
                await views.locator('strong').getByText('1,234').waitFor();
                assert.equal(await page.locator('[data-ga-metric="Sessions"]').innerText(),'213');
                assert.equal(await page.locator('.campaign-stats a').getAttribute('href'),'/campaigns/coaching');
                assert.equal(await page.locator('.traffic-chart svg').count(),3);
                assert.ok(await page.locator('.business-dashboard').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
                assert.equal(await views.getAttribute('href'),'/admin/search-performance#report-analytics');
            }
            if (href.includes('#')) {
                const target=page.locator('#'+href.split('#')[1]);
                await target.waitFor();
                assert.ok(await target.evaluate(focus),href);
                if (href.endsWith('#agent-guide')) {
                    await page.locator('.agent-guide__content').waitFor();
                    assert.ok(await page.locator('.agent-guide').evaluate(el=>el.open));
                    assert.match(await page.locator('.agent-guide__content').innerText(),/issue-owner-reports/);
                }
            }
            await open();
            assert.ok(await current.isVisible(),href);
        }
        if (mobile) await page.keyboard.press('Escape');
        assert.equal(opened.size,8);
        await page.goto(origin+'/admin/agent#agent-guide');
        await page.waitForURL(origin+'/admin/agent-activity#agent-guide');
        await page.locator('.agent-guide__content').waitFor();
        await activate(page.locator('#agent-guide'));
        assert.ok(await page.locator('.agent-guide__content').isHidden());
        await activate(page.locator('.admin-shortcuts a[href="#agent-guide"]'));
        await page.locator('.agent-guide__content').waitFor();
        assert.ok(await page.locator('#agent-guide').evaluate(focus));
        await page.goto(origin+'/admin?days=30#agent-insights');
        await page.waitForURL(origin+'/admin/agent-activity?days=30#agent-insights');
        assert.ok(await page.locator('#agent-insights').evaluate(focus));
        console.log('Owner shell link activations passed',width,links.length,'links across',opened.size,'groups');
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
    for(const disabled of [['blog'],['campaigns'],['blog','campaigns']]) {
        const flags=new URLSearchParams(disabled.map(name=>[name,'0']));
        await page.goto(origin+'/admin/customers?'+flags);
        await open();
        const expected=links.filter(link=>!disabled.some(name=>link==='/admin/'+name));
        assert.deepEqual(await side.locator('#admin-nav a').evaluateAll(els=>els.map(el=>el.getAttribute('href'))),expected);
        assert.deepEqual(await side.locator('#menu-content a').evaluateAll(els=>els.map(el=>el.pathname)),
            ['pages','blog','campaigns','media'].filter(name=>!disabled.includes(name)).map(name=>'/admin/'+name));
        if (mobile) await page.keyboard.press('Escape');
        await finder.click();
        assert.deepEqual(await destinations(),expected);
        for (const name of disabled) assert.equal(await page.locator(`.page-finder__results a[href$="/${name}"]`).count(),0);
        await page.keyboard.press('Escape');
    }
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
