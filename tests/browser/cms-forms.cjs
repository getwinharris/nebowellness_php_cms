// Isolated owner preview and public markup. Intercept every request, including email verification.
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),origin='https://cms-fixture.test';
async function check(browser,width,js,mode){
    const page=await browser.newPage({viewport:{width,height:844},hasTouch:width<744,javaScriptEnabled:js,serviceWorkers:'block'});
    const errors=[],writes=[];
    page.on('pageerror',e=>errors.push(e.message));
    page.setDefaultTimeout(5000);
    await page.route('**/*',r=>{
        const req=r.request(),u=new URL(req.url());
        if(u.origin!==origin)return r.abort();
        if(req.method()!=='GET'){
            writes.push([u.pathname, req.postData()]);
            return r.fulfill({json:{message:'Check your test mailbox'}});
        }
        if(['/admin/pages','/pages/fixture','/campaigns/first-coaching'].includes(u.pathname)){
            const html=execFileSync('php',['tests/fixtures/cms-page-view.php',u.pathname,mode],{
                cwd:root,env:{PATH:process.env.PATH,BAPX_TEST_MODE:'1',APP_URL:origin},encoding:'utf8'
            });
            return r.fulfill({contentType:'text/html',body:html});
        }
        const f=path.join(root,u.pathname);
        return f.startsWith(root+'/assets/')&&fs.existsSync(f)&&fs.statSync(f).isFile()?r.fulfill({path:f}):r.abort();
    });
    const dim=async()=>assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
    const booking=mode==='forms-booking';
    const available=mode==='forms'||booking?2:mode==='forms-missing'?1:0;
    await page.goto(origin+'/admin/pages');
    await dim();
    const preview=page.locator('.cms-preview .cms-document');
    assert.equal(await preview.locator('form,input,button,select,textarea').count(),0);
    assert.equal(await preview.locator('.cms-form-preview').count(),available);
    assert.equal(await preview.locator('.cms-form-unavailable').count(),2-available);
    assert.equal(await page.locator('[value="add:enquiry_form"]').count(),1);
    const fields=page.getByRole('combobox',{name:'Published programme'});
    assert.equal(await fields.count(),3);
    assert.equal(await fields.nth(1).inputValue(),'second');
    if(available<2)assert.match(await fields.nth(1).locator('option:checked').textContent(),/unavailable/);
    if(booking){
        assert.deepEqual(await preview.locator('.cms-form-preview h3').allTextContents(),
            ['Individual coaching','Creative business mentoring']);
        assert.equal(await preview.getByText('Book a consultation',{exact:true}).count(),2);
        assert.equal(await preview.locator('a,dl').count(),0);
    }else if(available===2){
        assert.match(await preview.innerText(),/Morning · Afternoon/);
        await fields.first().focus();await page.keyboard.press('ArrowDown');await page.keyboard.press('Enter');
        assert.equal(await fields.first().inputValue(),'second');
        assert.match(await preview.innerText(),/Individual coaching/);
    }
    assert.equal(writes.length,0);
    await page.goto(origin+'/pages/fixture');
    await dim();
    const forms=page.locator('.cms-enquiry form');
    const formCount=booking?0:available;
    assert.equal(await forms.count(),formCount);
    assert.equal(await page.locator('.cms-form-unavailable').count(),2-available);
    assert.equal(await page.locator('script[src*="email-otp.js"]').count(),formCount?1:0);
    assert.doesNotMatch(await page.content(),/Never expose private values/);
    if(booking){
        const blocks=page.locator('.campaign-booking--embedded');
        assert.deepEqual(await blocks.locator('.campaign-booking__programme').allTextContents(),
            ['Individual coaching','Creative business mentoring']);
        assert.equal(await blocks.locator('a[href="/book"]:visible').count(),2);
        assert.equal(await page.locator('.cms-document :is(form, .email-otp, [name=submission_token])').count(),0);
        assert.equal(writes.length,0);
    }
    if(formCount){
        assert.equal(await forms.first().getAttribute('action'),'/campaigns/first-coaching/enquire');
        assert.equal(await forms.first().locator('[name=phone]').count(),0);
        assert.ok(await forms.first().locator('select').evaluate(el=>el.required));
        assert.match(await page.locator('.cms-enquiry').first().innerText(),/INR 1,234\.05/);
        assert.ok(await page.locator('.cms-enquiry label').evaluateAll(labels=>labels.every(l=>l.control?.form===l.closest('form'))));
    }
    if(formCount===2){
        assert.equal(await page.getByRole('form',{name:'Individual coaching'}).count(),1);
        assert.equal(await page.getByRole('form',{name:'Creative business mentoring'}).count(),1);
        const tokens=await forms.locator('[name=submission_token]').evaluateAll(xs=>xs.map(e=>e.value));
        assert.equal(new Set(tokens).size,2);
        assert.doesNotMatch(await page.locator('.cms-enquiry').last().innerText(),/programme fee/);
        if(js){
            await forms.first().locator('[name=email]').fill('first@example.test');
            await forms.last().locator('[name=email]').fill('second@example.test');
            const button=forms.last().locator('.otp-send');
            if(width<744)await button.tap();else await button.press('Enter');
            await forms.last().getByText('Check your test mailbox').waitFor();
            assert.equal(writes.length,1);
            assert.equal(writes[0][0],'/forms/email-otp');
            assert.match(writes[0][1],/second@example.test/);
            assert.match(writes[0][1],/campaign:another-service/);
            assert.doesNotMatch(writes[0][1],/first@example/);
        }else assert.match(await forms.first().innerText(),/Enable JavaScript/);
    }
    if(formCount===2){
        await page.locator('.cms-programme-link').first().click();
        await page.waitForURL(origin+'/campaigns/first-coaching');
        await dim();
        assert.equal(await page.locator('#campaign-enquiry #campaign-email').count(),1);
        assert.equal(await page.locator('#campaign-enquiry .otp-send').count(),1);
        assert.equal(await page.locator('#campaign-enquiry .cms-programme-link').count(),0);
        assert.match(await page.locator('.campaign-hero').innerText(),/INR 1,234\.05/);
    }
    assert.deepEqual(errors,[]);
    await page.close();
    console.log(width,js,mode,'PASS');
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try{
        for(const width of [375,390,743,744,900,901,1440])await check(browser,width,true,'forms');
        await check(browser,375,false,'forms');
        for(const width of [375,390,1440])await check(browser,width,width!==375,'forms-booking');
        await check(browser,390,true,'forms-missing');
        await check(browser,1440,true,'forms-unavailable');
    }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
