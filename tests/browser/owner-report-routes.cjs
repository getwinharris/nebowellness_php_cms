// Shared isolated PHP router. No service credentials or customer records.
'use strict';
const assert = require('node:assert/strict');
module.exports = async ({base,browser,db,owner,customer})=>{
    const page = await browser.newPage({serviceWorkers:'block'});
    const context = page.context();
    await page.route('**/*', r=>r.request().url().startsWith(base+'/') ? r.continue() : r.abort());
    const call = async (form, expected) => {
        const response = await context.request.post(base+'/admin/agent/ask',{form,maxRedirects:0});
        assert.equal(response.status(),expected);
        if (expected===302) return response.headers().location;
        assert.match(response.headers()['cache-control'],/no-store/);
        const text=await response.text();
        assert.doesNotMatch(text,/private-fixture|account@example|transcript|customer_id/);
        const data=JSON.parse(text);
        if(expected!==200) assert.deepEqual(Object.keys(data),['error']);
        return data;
    };
    const request={quick_report:'support'};
    assert.equal(await call(request,302),'/login');
    await context.addCookies([{name:'client_fixture',value:customer,url:base}]);
    assert.equal(await call(request,302),'/');
    await context.clearCookies();
    await context.addCookies([{name:'owner_fixture',value:owner,url:base}]);
    await page.goto(base+'/admin/settings');
    const _csrf = await page.locator('input[name=_csrf]').first().inputValue();
    await call(request,419);
    await call({...request,_csrf,role:'admin'},422);
    await call({...request,_csrf,message:'Do not run inference'},422);
    await call({quick_report:'clinic_context',_csrf},422);
    db.users={a:{id:'a',email:'account@example.test'}};
    db.consultants={a:{id:'a'},b:{id:'b'}};
    db.support_tickets={
        a:{id:'a'.repeat(16),status:'open',message:'private-fixture'},
        b:{id:'b'.repeat(32),status:'closed',message:'private-fixture',reply:'done'},
        old:{id:'legacy',status:'open',message:'private-fixture'},
        empty:{id:'c'.repeat(16),status:'open',message:' '},
    };
    db.appointments={a:{id:'a',status:'completed'}};
    db.contact_submissions={a:{id:'a',campaign_slug:'test',created_at:Math.floor(Date.now()/1000)-50,status:'read',message:'private-fixture'}};
    const original = JSON.stringify(db);
    for(const [report,source,metrics] of [
        ['overview','/admin',[1,2,2,1]],['support','/admin/support-tickets',[2,1,1,1]],
        ['appointments','/admin/appointments',[1,1,0,0]],['therapy','/admin/contact-submissions',[1,0,1,0]],
    ]){
        const data=await call({_csrf,quick_report:report},200);
        assert.deepEqual(Object.keys(data).sort(),['metrics','report','scope','source']);
        assert.equal(data.source,source);
        assert.equal(data.report,report);
        assert.deepEqual(data.metrics.map(m=>m.value),metrics);
        assert.ok(data.metrics.every(m=>Object.keys(m).length===2 && typeof m.label==='string'));
        assert.equal(JSON.stringify(db),original);
    }
    await page.goto(base+'/admin/agent');
    await page.locator('#agent-input').fill('Keep this draft');
    await page.locator('#agent-report-open').click();
    await page.locator('.agent-reports__metrics dd').first().waitFor({timeout:6000});
    assert.deepEqual(await page.locator('.agent-reports__metrics dd').allTextContents(),['1','2','2','1']);
    await page.locator('[data-report=support]').press('Enter');
    await page.locator('#agent-reports a[href="/admin/support-tickets"]').waitFor({timeout:6000});
    assert.deepEqual(await page.locator('.agent-reports__metrics dd').allTextContents(),['2','1','1','1']);
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#agent-input').inputValue(),'Keep this draft');
    assert.equal(JSON.stringify(db),original);
    db.contact_submissions.a.created_at='invalid';
    await call({_csrf,quick_report:'therapy'},503);
    db.settings.app_settings.module_campaigns='0';
    await call({_csrf,quick_report:'therapy'},404);
    await page.close();
    console.log('PASS guest and customer denial, CSRF, fixed reports, data isolation, no mutations, disabled module and unavailable data');
};
