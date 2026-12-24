// Synthetic owner pages and intercepted GETs only. No database, email or model requests.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync} = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../..');
const origin = 'https://fixture.test';
const env = {PATH:process.env.PATH, BAPX_TEST_MODE:'1', APP_URL:origin,
    BAPX_MYSQL_HOST:'127.0.0.1', BAPX_MYSQL_PORT:'1', BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'};
const cache = new Map();
function render(uri) {
    if (cache.has(uri)) return cache.get(uri);
    const html = execFileSync('php',['-d','allow_url_fopen=0','-d','disable_functions=curl_exec,mail','-r',String.raw`
        $_SERVER['REQUEST_METHOD']='GET';
        $_SERVER['REQUEST_URI']=$argv[1];
        $_SERVER['HTTP_HOST']='fixture.test';
        require 'app/bootstrap.php';
        $_SESSION['user']=['role'=>'admin','email'=>'owner@example.test'];
        $_SESSION['csrf_token']='fixture';
        $settings=['id'=>'app_settings','module_blog'=>'1','module_campaigns'=>'1'];
        (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$settings);
        $path=parse_url($argv[1],PHP_URL_PATH);
        $pageTitle='Integrations';
        if ($path==='/admin/settings') {
            $pageTitle='Settings';
            $settings['consultation_fees']=[['id'=>'visit','title'=>'First visit','amount_minor'=>50000,'currency'=>'INR',
                'status'=>'published','display_order'=>0,'min_minutes'=>30,'max_minutes'=>30,'description'=>'','inclusions'=>[]]];
            $adminCredentials=['username'=>'owner','email'=>'owner@example.test'];
        }
        if ($path==='/admin/site-profile') {
            $pageTitle='Site profile';
            $publishedProfile=App\Services\SiteProfileService::resolve($settings);
            $editor=['revision'=>'revision','values'=>$publishedProfile,'state'=>['draft'=>null,'can_restore'=>false]];
            $catalogue=App\Services\SiteNavigationService::catalogue($publishedProfile,['blog'=>true,'campaigns'=>true],false,[],false);
            $items=App\Services\SiteNavigationService::defaults($catalogue);
            $navigationEditor=['catalogue'=>$catalogue,'items'=>$items,'revision'=>'revision',
                'state'=>['draft'=>null,'can_restore'=>false],'live'=>App\Services\SiteNavigationService::visible($items,$catalogue),'preview'=>null];
        }
        $csrf='fixture';
        $secrets=array_fill_keys(['smtp_password','ai_api_key','openrouter_api_key','google_reporting_key','google_client_id','razorpay_key_id','razorpay_test_key_id','cashfree_live_app_id','cashfree_live_secret_key'],'NEVER-RENDER');
        $routing=['agents'=>['Enterprise'=>['next'=>'openrouter/free','failures'=>1],'Support'=>['next'=>null,'failures'=>0]],'pauses'=>['gemma-4-31b-it'=>1700000000]];
        $secrets['cashfree_mode']='live';
        $cashfreeChecks=['live'=>['result'=>'reachable','checked_at'=>'2026-12-24T14:00:00+05:30']];
        $googleCallbackUri='https://fixture.test/callback';
        if (str_contains($argv[1],'unavailable')) $secrets['cashfree_unavailable']=true;
        if (str_contains($argv[1],'ai-result')) $_SESSION['ai_test_result']=['ok'=>false,'message'=>'Fixture probe failed'];
        if (str_contains($argv[1],'mail-result')) $_SESSION['mail_test_result']=['ok'=>false,'message'=>'Fixture transport failed'];
        $viewFile=app_path('views'.$path.'.php');
        require app_path('views/layouts/admin.php');`,uri],{cwd:root,env,encoding:'utf8'});
    assert.doesNotMatch(html,/NEVER-RENDER|Fatal error|Warning:/);
    cache.set(uri,html);
    return html;
}
async function check(browser,width,javaScriptEnabled=true) {
    const page=await browser.newPage({viewport:{width,height:844},hasTouch:width<768,
        javaScriptEnabled,serviceWorkers:'block',reducedMotion:'reduce'});
    page.setDefaultTimeout(3500);
    page.setDefaultNavigationTimeout(15000); // Each cold document starts a PHP fixture process.
    const errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    await page.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.origin!==origin || request.method()!=='GET') return route.abort();
        if(request.resourceType()==='document') return route.fulfill({contentType:'text/html',body:render(url.pathname+url.search)});
        const file=path.join(root,url.pathname);
        return url.pathname.startsWith('/assets/') && existsSync(file) ? route.fulfill({path:file}) : route.abort();
    });
    const go=route=>page.goto(origin+'/admin/'+route);
    for(const route of ['integrations','settings','site-profile']) {
        await go(route);
        const metrics=await page.evaluate(()=>[document.documentElement.scrollHeight,document.documentElement.scrollWidth-innerWidth]);
        console.log(width,route,metrics);
        assert.equal(metrics[1],0);
        if(javaScriptEnabled && process.env.CAPTURE) await page.screenshot({path:process.env.CAPTURE+'-'+width+'-'+route+'.png'});
    }
    const visible=async selector=>assert.ok(await page.locator(selector).isVisible(), selector);
    const fit=async()=>assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
    const contact=page.locator('.identity-group').filter({has:page.locator('#profile-public_email')});
    if(javaScriptEnabled) await contact.locator('summary').press('Enter');
    await page.fill('#profile-public_email','no-domain');
    if(javaScriptEnabled) await contact.locator('summary').press('Enter');
    await page.locator('[name=profile_action][value=save_draft]').click();
    await visible('#profile-public_email');
    assert.ok(await page.locator('#profile-public_email').evaluate(e=>document.activeElement===e));
    await go('integrations');
    for (const field of ['google_reporting_key','smtp_password','ai_api_key','openrouter_api_key','google_client_id','razorpay_key_id','razorpay_test_key_id','cashfree_live_app_id','cashfree_live_secret_key']) {
        const input=field==='razorpay_key_id' ? page.locator('#razorpay-settings input[readonly]') : page.locator('[name="'+field+'"]');
        assert.equal(await input.inputValue(),'');
        assert.equal(await input.getAttribute('placeholder'),'••••••••');
    }
    assert.equal(await page.locator('[name="google_pagespeed_key"]').getAttribute('placeholder'),'Not configured');
    assert.equal(await page.locator('#cashfree .connection-result').innerText(),'Cashfree reachable');
    assert.ok(!(await page.content()).includes('NEVER-RENDER'));
    const picker=page.locator('.owner-focus__nav select');
    const open=async id=>{
        if(width<1100) await picker.selectOption(id);
        else await page.locator('.owner-focus__nav a[href="#'+id+'"]').press('Enter');
        await page.locator('#'+id).waitFor();
        if(width>=1100) await page.waitForFunction(key=>document.activeElement.id===key,id);
        await fit();
    };
    if(javaScriptEnabled) {
        assert.ok(await page.evaluate(()=>document.documentElement.scrollHeight<2800));
        if(width>=1100) {
            assert.ok(await page.locator('.owner-focus__nav').evaluate(nav=>{
                const box=nav.getBoundingClientRect();
                return [...nav.querySelectorAll('a')].every(a=>{
                    const r=a.getBoundingClientRect();
                    return r.left>=box.left && r.right<=box.right && r.height>=44;
                });
            }));
        } else {
            assert.ok(await picker.evaluate(s=>s.getBoundingClientRect().height>=44));
            await picker.press('ArrowDown');
            await visible('#model-settings');
            await page.goBack();
            await page.locator('#cashfree').waitFor();
        }
        const destinations=await page.locator('[data-owner-area]').evaluateAll(p=>p.map(e=>e.id));
        assert.equal(destinations.length,14);
        for(const id of destinations.slice(1)) await open(id);
        await page.locator('.admin-shortcuts a[href="#model-settings"]').press('Enter');
        await page.locator('#model-settings').waitFor();
        assert.ok(await page.locator('#model-settings').evaluate(e=>e===document.activeElement));
        await page.fill('[name=agent_name]','Draft agent');
        await open('google-reporting');
        await page.fill('[name=google_reporting_property]','invalid');
        await open('mail-settings');
        await page.fill('[name=smtp_host]','relay.example.test');
        assert.equal(await page.locator('[data-owner-shared] form').evaluate(f=>new URL(f.action).searchParams.get('section')), 'mail-settings');
        const form=page.locator('[data-owner-shared] form');
        await form.locator('button.btn-primary').click();
        const invalid=page.locator('[name=google_reporting_property]');
        assert.ok(await invalid.evaluate(input=>input===document.activeElement));
        assert.equal(await picker.inputValue(),'google-reporting');
        await invalid.fill('123');
        const confirmation=form.locator('[name=confirm_removal]');
        assert.equal(await confirmation.isVisible(),false);
        await page.check('[name=disconnect_google_reports]');
        await confirmation.check();
        await open('mail-settings');
        await form.locator('details.credential-removal summary').press('Enter');
        await form.locator('[name="remove_credentials[]"]').first().check();
        await open('model-settings');
        assert.match(await page.locator('[data-owner-changes]').innerText(),/Credential removal.*selected for removal: 2/);
        const routing=page.locator('.model-rotation');
        assert.match(await routing.innerText(),/1 of 3 failures/);
        assert.match(await routing.innerText(),/Cooling down/);
        assert.match(await routing.innerText(),/paused until .* UTC/);
        assert.equal(await routing.locator('[name=ai_rotation]').inputValue(),'extended');
        assert.equal(await routing.locator('[name=ai_cooldown_seconds]').inputValue(),'60');
        await routing.locator('[name=ai_rotation]').selectOption('gemma');
        await routing.locator('[name=ai_failure_limit]').fill('2');
        await routing.locator('[name=ai_cooldown_seconds]').fill('90');
        const values=await form.evaluate(f=>Object.fromEntries(new FormData(f)));
        assert.deepEqual([values.ai_rotation,values.ai_failure_limit,values.ai_cooldown_seconds,values.openrouter_api_key],['gemma','2','90','']);
        assert.equal(values.agent_name,'Draft agent');
        assert.equal(await form.evaluate(f=>new URL(f.action).searchParams.get('section')), 'model-settings');
        assert.ok(!('section' in values));
        assert.equal(values.google_reporting_property,'123');
        assert.equal(values.smtp_host,'relay.example.test');
        assert.equal(values.google_pagespeed_key,'');
        assert.ok(values._csrf && values['remove_credentials[]']);
        assert.equal(await confirmation.isChecked(),false);
        assert.equal(await confirmation.evaluate(input=>input.required),true);
        assert.ok(!('cashfree_action' in values || 'probe_mode' in values || 'test_email' in values));
        for(const [query,id] of [['mail-result','test-email'],['ai-result','test-ai']]) {
            await go('integrations?'+query);
            await visible('#'+id+' [role=status]');
            assert.equal(await picker.inputValue(),id);
        }
        await go('integrations?unavailable#mail-settings');
        await visible('#cashfree [role=alert]');
        await visible('[name=smtp_host]');
        await go('settings');
        await page.fill('#clinic-phones','+12025550123');
        for(const id of ['consultation-catalogue','foundation-settings','admin-login','site-modules','contact-channels']) await open(id);
        assert.equal(await page.inputValue('#clinic-phones'),'+12025550123');
    } else {
        await visible('[name=google_pagespeed_key]');
        await visible('[name=probe_model]');
        await visible('[name=test_email]');
        await go('settings#site-modules');
        await visible('[name=admin_username]');
        await visible('#site-modules form');
    }
    for(const [hash,field] of [['pagespeed-settings','google_pagespeed_key'],['model-settings','agent_name'],
        ['mail-settings','smtp_host'],['google-reporting','google_reporting_property'],['cashfree','cashfree_mode']]){
        await go('integrations#'+hash);
        await page.locator('[name='+field+']').waitFor();
        await fit();
    }
    if (width === 375 || width === 1440) {
        // A browser can restore checked boxes independently of our change notice.
        await go('integrations#google-reporting');
        await page.locator('[name=disconnect_google_reports]').check();
        await page.locator('.credential-removal summary').press('Enter');
        await page.locator('[name="remove_credentials[]"]').first().check();
        const selected = () => page.locator('[data-owner-shared] form').evaluate(form => {
            const data = new FormData(form);
            return [data.has('disconnect_google_reports'), data.has('remove_credentials[]')];
        });
        assert.deepEqual(await selected(), [true, true]);
        await go('settings');
        await page.goBack();
        await page.locator('#google-reporting').waitFor();
        assert.deepEqual(await selected(), [false, false], 'Back must not reselect credential removals');
    }
    assert.deepEqual(errors,[]);
    await page.close();
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try {
        for(const width of [375,390,1099,1100,1440]) await check(browser,width);
        await check(browser,375,false);
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
