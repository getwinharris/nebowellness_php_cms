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
        $modelConfig=['configured'=>$argv[1]!=='off','model'=>'Demo'];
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
    const sent=[], errors=[], reports=[];
    const sources={overview:'/admin',support:'/admin/support-tickets',therapy:'/admin/contact-submissions',appointments:'/admin/appointments'};
    const labels={
        overview:['Registered users','Practitioners','Support enquiries','Historical appointments'],
        support:['Total','Open','Awaiting reply','Closed'],
        therapy:['Requests','New','Read','Closed'],
        appointments:['Total','Completed','Cancelled','Declined'],
    };
    let fault=null, resolveSlow;
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/*',route=>{
        const request=route.request(), url=new URL(request.url());
        if(url.origin!==origin) return route.abort();
        if(url.pathname==='/admin/agent/ask' && request.method()==='POST') {
            const fields=new URLSearchParams(request.postData());
            if(fields.get('_csrf')!=='fixture') errors.push('Missing token');
            if(fields.has('quick_report')) {
                const report=fields.get('quick_report');
                if(JSON.stringify([...fields.keys()].sort())!=='["_csrf","quick_report"]' ||
                    !Object.hasOwn(sources,report) || request.headers().accept!=='application/json') {
                    errors.push('Unexpected report payload');
                    return route.abort();
                }
                reports.push(report);
                const scope={
                    overview:'Current totals across the site.',
                    support:'All inbox enquiries. Awaiting reply includes closed enquiries without a reply.',
                    therapy:'Programme enquiries received in the last 30 days. These counts do not confirm any appointments.',
                    appointments:'Historical appointments only. Current therapy requests are separate.',
                }[report];
                const result={report,source:sources[report],scope,
                    metrics:labels[report].map((label,i)=>({label,value:[14,7,4,3][i]}))};
                if(fault==='unavailable') return route.fulfill({status:503,json:{error:'Private diagnostic detail'}});
                if(fault==='login') return route.fulfill({contentType:'text/html',body:'Sign in'});
                if(fault==='wrong') result.report='therapy';
                if(fault==='source') result.source='/admin/logout';
                if(fault==='extra') result.contacts=['Private contact'];
                if(fault==='metric') result.metrics[0].message='Private message';
                if(fault==='invalid') result.metrics[0].value=-1;
                if(fault==='empty') result.metrics=[];
                if(fault==='many') result.metrics.push(...result.metrics);
                if(fault==='scope') result.scope='x'.repeat(161);
                if(fault==='label') result.metrics[0].label='x'.repeat(61);
                if(fault==='literal') result.metrics[0].label='<b>Literal</b>';
                if(fault==='slow') {
                    resolveSlow(()=>route.fulfill({json:result}).catch(()=>{}));
                    return;
                }
                return route.fulfill({json:result});
            }
            const action=fields.get('conversation_action');
            if(action) {
                const turns=action==='history' ? [{question:'Sample question',response:{answer:'Saved answer'+' Long line of synthetic history.'.repeat(600),
                    response_mode:'model_with_retrieval',sources:['/admin/contact-submissions','/logout']}}] : [];
                if (turns.length && page.url().endsWith('#legacy')) turns[0].response.response_mode='verified_form';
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
        assert.equal(await page.evaluate(()=>document.documentElement.scrollHeight-innerHeight),0);
        const main=await page.locator('.admin-main').boundingBox(), form=await page.locator('#agent-form').boundingBox();
        assert.ok(Math.abs(main.x+main.width/2-form.x-form.width/2)<2,JSON.stringify({main,form}));
        const box=await page.locator('#agent-submit').boundingBox();
        assert.ok(box.height>=44 && box.y>580 && box.y+box.height<=844,JSON.stringify(box));
    };
    await page.goto(origin+'/admin/agent');
    await layout();
    const openReports=page.locator('#agent-report-open'), dialog=page.locator('#agent-reports');
    const refresh=dialog.locator('[data-report-refresh]'), source=dialog.locator('a');
    const choose=key=>dialog.locator('[data-report="'+key+'"]');
    const snapshot=async (key,expectedLabels=labels[key])=>{
        await source.waitFor();
        assert.equal(await source.getAttribute('href'),sources[key]);
        assert.equal(await source.getAttribute('target'),'_blank');
        assert.equal(await choose(key).getAttribute('aria-pressed'),'true');
        assert.deepEqual(await dialog.locator('dt').allTextContents(),expectedLabels);
        assert.deepEqual(await dialog.locator('dd').allTextContents(),['14','7','4','3']);
        assert.ok(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1 && el.getBoundingClientRect().bottom<=innerHeight));
        assert.ok(await dialog.locator('button,a').evaluateAll(items=>items.every(el=>el.getBoundingClientRect().height>=44)));
    };
    assert.deepEqual(reports,[]);
    if(process.env.REPORT_SHOTS) await page.screenshot({path:path.join(process.env.REPORT_SHOTS,'after-'+width+'.png')});
    await input.fill('Unsent private draft');
    await enter(openReports);
    await snapshot('overview');
    assert.ok(await choose('overview').evaluate(focused));
    for(const key of ['support','therapy','appointments']) {
        await enter(choose(key));
        await snapshot(key);
        if(key==='support') {
            if(width===1440) await choose(key).hover();
            assert.ok(await choose(key).evaluate(el=>getComputedStyle(el).backgroundColor==='rgb(21, 53, 90)'));
            if(process.env.REPORT_SHOTS) {
                await page.waitForTimeout(320);
                await page.screenshot({path:path.join(process.env.REPORT_SHOTS,'report-'+width+'.png')});
            }
        }
    }
    assert.deepEqual(reports,['overview','support','therapy','appointments']);
    if(width===375) {
        for(fault of ['unavailable','login','wrong','source','extra','metric','invalid','empty','many','scope','label']) {
            await enter(refresh);
            await dialog.getByText(/Refresh to try again/).waitFor();
            assert.equal(await dialog.locator('dd,a[href]').count(),0);
            if(process.env.REPORT_SHOTS && fault==='unavailable') {
                await page.screenshot({path:path.join(process.env.REPORT_SHOTS,'error-'+width+'.png')});
            }
            assert.doesNotMatch(await dialog.innerText(),/Private diagnostic|Private message|Private contact/);
        }
        fault='literal';
        await enter(refresh);
        await snapshot('appointments',['<b>Literal</b>', ...labels.appointments.slice(1)]);
        assert.equal(await dialog.locator('dt').first().textContent(),'<b>Literal</b>');
        assert.equal(await dialog.locator('b').count(),0);
        const slow=new Promise(resolve=>{ resolveSlow=resolve; });
        fault='slow';
        await enter(choose('support'));
        await dialog.getByText(/Loading Support/).waitFor();
        const release=await slow;
        fault=null;
        await enter(choose('overview'));
        await snapshot('overview');
        await release();
        await snapshot('overview');
    }
    await page.keyboard.press('Escape');
    await dialog.waitFor({state:'hidden'});
    await page.waitForFunction(()=>document.activeElement.id==='agent-report-open');
    assert.equal(await input.inputValue(),'Unsent private draft');
    assert.deepEqual(sent,[]);
    await input.fill('');
    assert.equal(await page.locator('#agent-traces-title').count(),0);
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
    await enter(openReports);
    await snapshot('overview');
    await dialog.evaluate(el => {
        el.querySelector('[data-report-close]').addEventListener('click', () => {
            document.querySelector('#agent-clear').focus();
        }, {once:true});
    });
    await enter(dialog.locator('[data-report-close]'));
    await link.waitFor();
    await page.waitForFunction(()=>!document.querySelector('#agent-reports dd'));
    assert.ok(await page.locator('#agent-clear').evaluate(focused));
    await enter(page.locator('#agent-clear'));
    await page.locator('#agent-welcome').waitFor();
    assert.deepEqual(sent,[therapy,'clear']);
    assert.equal(await page.locator('#agent-guide,.agent-diagnostics,.admin-page-nav,.agent-workflows').count(),0);
    for (const hash of ['#agent-guide','#agent-traces-title']) {
        assert.equal(await page.locator('#menu-agents a[href="/admin/agent-activity'+hash+'"]').count(),1);
    }
    await page.goto(origin+'/admin/agent?mode=history#legacy');
    await page.locator('#agent-clear:enabled').waitFor();
    assert.ok(await page.locator('#agent-welcome').isVisible());
    assert.ok(await page.locator('#agent-messages').isHidden());
    assert.equal(await page.getByText('Saved answer',{exact:false}).count(),0);
    await page.goto(origin+'/admin/agent?mode=history');
    await page.getByText('Saved answer',{exact:false}).waitFor();
    assert.ok(await page.locator('#agent-welcome').isHidden());
    const log=page.locator('#agent-messages');
    const before=await input.boundingBox();
    await log.evaluate(el=>{el.scrollTop=0;});
    await log.hover();
    await page.mouse.wheel(0,500);
    await page.waitForFunction(()=>document.querySelector('#agent-messages').scrollTop>0);
    await input.hover();
    await page.mouse.wheel(0,700);
    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    assert.equal(await page.evaluate(()=>scrollY),0);
    assert.deepEqual(await input.boundingBox(),before);
    await page.setViewportSize({width,height:375});
    await page.waitForSelector('html[data-chat-viewport="compact"]');
    await input.fill('Draft line\n'.repeat(12));
    assert.ok(await log.evaluate(el=>el.clientHeight>0));
    assert.ok(await page.locator('#agent-submit').evaluate(el=>el.getBoundingClientRect().bottom<=innerHeight));
    await input.fill('');
    await page.setViewportSize({width,height:844});
    await page.waitForSelector('html[data-chat-viewport="full"]');
    await layout();
    assert.equal(await page.locator('.agent-result-links a').getAttribute('href'),'/admin/contact-submissions');
    await enter(openReports);
    await snapshot('overview');
    await page.keyboard.press('Escape');
    await page.getByText('Saved answer',{exact:false}).waitFor();
    await page.goto(origin+'/admin/agent?mode=off');
    assert.equal(await choose('therapy').count(),0);
    await enter(openReports);
    await snapshot('overview');
    await enter(dialog.locator('[data-report-close]'));
    assert.equal(await page.locator('.agent-suggestion').count(),2);
    assert.equal(await page.locator('[data-shortcut]').count(),2);
    assert.equal(await page.locator('#admin-nav a[href="/admin/therapy"]').count(),1);
    assert.equal(await page.locator('#admin-nav a[href="/admin/campaigns"]').count(),0);
    if (width === 375) {
        await page.setViewportSize({width,height:280});
        await input.fill('An unsent draft');
        await plus.tap();
        await page.locator('[data-shortcut]').first().tap();
        assert.equal(await input.inputValue(),'An unsent draft');
        const warning=page.locator('#agent-composer-status');
        assert.ok(await warning.isVisible());
        assert.ok(await warning.evaluate(el=>el.getBoundingClientRect().bottom<=innerHeight));
        assert.ok(await page.locator('#agent-welcome').evaluate(el=>el.clientHeight>0));
        await page.setViewportSize({width,height:844});
    }
    await input.fill(therapy);
    await input.press('Enter');
    await page.locator('.agent-retry').waitFor();
    assert.equal(await link.count(),0);
    assert.deepEqual(sent,[therapy,'clear','history','history',therapy]);
    assert.deepEqual(errors,[]);
    console.log('Workspace, private reports, palette, attachments, failure fallback, new chat, diagnostics, history and module gates passed',width);
    await page.close();
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try { for (const width of [1440,375,390,743,744]) await verify(browser,width); }
    finally { await browser.close(); }
})().catch(error=>{ console.error(error); process.exitCode=1; });
