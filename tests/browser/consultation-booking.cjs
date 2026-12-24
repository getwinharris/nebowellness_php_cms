'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');

const fs=require('node:fs'),path=require('node:path');

async function programmeBooking({browser,p,base,width,go,dim,db,stage}){
    const slug='demo-'+width, programmePath='/campaigns/'+slug;
    db.campaign_pages={active:{
        id:'active',slug,status:'published',title:'Individual coaching',homepage_program:true,
        body:'## Your goals\n\n- Meal planning\n- Daily habits\n\n### Getting ready\n\n1. Choose a time\n2. Bring your notes',
        cta_url:'/contact',cta_label:'Talk to our team',form_require_otp:true
    }};
    const settings=db.settings.app_settings;
    stage('programme enquiry fallback');
    settings.booking_schedule.enabled=false;
    await go(p,programmePath);
    assert.equal(await p.locator('#campaign-enquiry form').getAttribute('action'),programmePath+'/enquire');
    assert.equal(await p.locator('#campaign-enquiry .otp-send').count(),1);
    assert.ok(await p.locator('.campaign-page__actions a[href="#campaign-enquiry"]').isVisible());
    assert.equal(await p.locator('.campaign-page a[href="/book"]').count(),0);
    settings.booking_schedule.enabled=true;

    if (width===375) {
        stage('programme enquiry retry across a scheduling change');
        const form=p.locator('#campaign-enquiry form');
        const csrf=await form.locator('[name=_csrf]').inputValue();
        const token=await form.locator('[name=submission_token]').inputValue();
        db.campaign_pages.active.form_phone='required';
        for(const [submission_token,notice] of [[token,/questions or price have changed/],[token,/expired/]]){
            const rejected=await p.request.post(base+programmePath+'/enquire',{
                form:{_csrf:csrf,submission_token}, maxRedirects:0
            });
            assert.equal(rejected.status(),302);
            assert.equal(rejected.headers().location,programmePath+'#campaign-enquiry');
            await p.reload({waitUntil:'domcontentloaded'});
            assert.match(await p.locator('#campaign-enquiry [role=alert]').innerText(),notice);
            assert.notEqual(await form.locator('[name=submission_token]').inputValue(),token);
            assert.equal(await form.locator('.otp-send').count(),1);
        }
    }
    stage('programme directory');
    await go(p,'/campaigns');
    await dim(p);
    assert.ok(await p.locator('.campaign-index h1').evaluate(el=>Number(getComputedStyle(el).fontWeight)>=700));
    assert.equal(await p.locator('.campaign-index__actions > a').getAttribute('href'),'/book');
    await p.locator('.campaign-index .therapy-feature').press('Enter');
    await p.waitForURL(base+programmePath);
    await dim(p);
    const programme=p.locator('.campaign-page');
    assert.equal(await programme.locator('form, .email-otp, a[href="#campaign-enquiry"], a[href="/contact"]').count(),0);
    assert.equal(await p.locator('script[src*="/email-otp.js"]').count(),0);
    assert.equal(await programme.locator('.campaign-page__body ul li, .campaign-page__body ol li').count(),4);
    assert.equal(await programme.locator('.campaign-steps > li').count(),3);
    const weights=await programme.locator('h1, h2, h3').evaluateAll(nodes=>nodes.map(el=>Number(getComputedStyle(el).fontWeight)));
    assert.ok(weights.length>=4 && weights.every(weight=>weight>=700),'programme heading weights '+weights);
    assert.ok(await programme.locator('h1, h2, h3, li').evaluateAll(nodes=>
        nodes.every(el=>getComputedStyle(el).animationName==='none')),'respect reduced motion');

    const actions=['.campaign-hero__actions','.campaign-page__actions','#campaign-enquiry'];
    const visibleActions=width<744?actions.filter(section=>section!=='.campaign-page__actions'):actions;
    const verifyActions=async page=>{
        for(const section of actions){
            const link=page.locator(section+' a[href="/book"]');
            assert.equal(await link.count(),1,section);
            assert.equal(await link.isVisible(),visibleActions.includes(section),section);
        }
    };
    await verifyActions(p);
    for(const section of visibleActions){
        stage('programme booking '+section);
        if(section!==actions[0])await go(p,programmePath);
        const link=p.locator(section).getByRole('link',{name:/book/i});
        assert.equal(await link.getAttribute('href'),'/book');
        await Promise.all([p.waitForURL(base+'/book'),width<744?link.tap():link.press('Enter')]);
        assert.ok(await p.locator('[data-book-step="1"] .booking-card').first().isVisible());
    }
    if(width===1440){
        stage('programme list motion');
        await p.emulateMedia({reducedMotion:'no-preference'});
        await go(p,programmePath);
        for(const selector of ['.campaign-page__body ul li','.campaign-steps li']){
            await p.locator(selector).first().scrollIntoViewIfNeeded();
            await p.waitForFunction(s=>getComputedStyle(document.querySelector(s)).animationName!=='none',selector);
        }
        await p.emulateMedia({reducedMotion:'reduce'});
    }
    if(width===390){
        stage('programme booking without JavaScript');
        const native=await browser.newPage({viewport:{width,height:844},javaScriptEnabled:false,serviceWorkers:'block'});
        try{
            await native.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
            await go(native,programmePath);
            await dim(native);
            await verifyActions(native);
            await native.locator('#campaign-enquiry a[href="/book"]').press('Enter');
            await native.waitForURL(base+'/book');
            assert.ok(await native.locator('.booking noscript a[href="/contact#contact-form"]').isVisible());
        }finally{await native.close();}
    }
    console.log(width,'PASS programme enquiry fallback and native booking links');
}

module.exports=async ({tmp,browser,p,base,width,customer,owner,go,dim,db,stage})=>{
    const settings=db.settings.app_settings;
    settings.booking_schedule=JSON.parse(execFileSync('php',['-r',String.raw`
        require 'app/Services/BookingSchedule.php';
        echo json_encode(['enabled'=>true]+App\Services\BookingSchedule::fromSettings([]));
    `],{encoding:'utf8'}));
    settings.consultation_fees=['Initial consultation','Focused consultation','Follow-up'].map((title,i)=>({
        id:'visit-'+i,title,badge:i===0?'Recommended for new clients':'',description:'A consultation for your care plan.',currency:'INR',amount_minor:[100000,70000,50000][i],
        min_minutes:[75,45,30][i],max_minutes:[75,45,30][i],inclusions:['Individual review','Next steps'],
        display_order:i,status:'published',bookable:true,payment_enabled:false
    }));
    await programmeBooking({browser,p,base,width,go,dim,db,stage});
    const step=async n=>{
        stage('step '+n);
        await p.locator('[data-book-step="'+n+'"]:visible').waitFor({timeout:18000});
        assert.equal(await p.locator('[data-book-step]:visible').count(),1);
        await dim(p);
        if(process.env.BOOKING_SCREENSHOTS)await p.locator('.booking').screenshot({path:'/tmp/nb-book-'+width+'-'+n+'.png'});
    };
    const first=p.locator('.booking-card').first();
    const appearance=()=>first.evaluate(el=>{
        const s=getComputedStyle(el);
        return {scale:s.scale,shadow:s.boxShadow,border:s.borderColor};
    });
    if(width===1440){
        stage('card preference disabled');
        const prior=settings.interaction;
        settings.interaction={enabled:'on',style:'orbit',colour:'',cards:'off'};
        await go(p,'/book?service=visit-1');
        assert.equal(await p.locator('body').getAttribute('data-card-feedback'),'off');
        const rest=await appearance();
        await first.hover();
        assert.deepEqual(await appearance(),rest);
        assert.equal(await first.getAttribute('data-card-hover'),null);
        await first.click();
        assert.ok(await first.locator('input').isChecked());
        if(prior===undefined)delete settings.interaction;else settings.interaction=prior;
    }
    stage('catalogue');
    await go(p,'/contact');
    await p.locator('a[href="/book?service=visit-1"]').click();
    await step(1);
    assert.equal(await p.locator('[name=service_id]:checked').inputValue(),'visit-1');
    stage('consultation card feedback and selection');
    if(width===1440){
        await p.mouse.move(1,1);
        const rest=await appearance();
        await first.hover();
        assert.equal((await appearance()).scale,'none','reduced motion keeps the choice stationary');
        assert.notEqual((await appearance()).border,rest.border);
        await p.emulateMedia({reducedMotion:'no-preference'});
        await p.waitForFunction(()=>Number(getComputedStyle(document.querySelector('.booking-card')).scale)>1);
        await p.mouse.down();
        assert.equal(await first.getAttribute('data-card-press'),'');
        await p.mouse.up();
        assert.equal(await first.getAttribute('data-card-press'),null);
        await p.mouse.move(1,1);
        await p.emulateMedia({reducedMotion:'reduce'});
        await first.locator('input').press('ArrowRight');
        const selected=p.locator('.booking-card:has(input:checked)');
        assert.equal(await selected.getAttribute('data-card-key'),'');
        assert.equal(await selected.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
        const touch={pointerType:'touch',pointerId:8,isPrimary:true,button:0};
        await selected.dispatchEvent('pointerdown',touch);
        await selected.dispatchEvent('pointercancel',touch);
        assert.equal(await selected.getAttribute('data-card-key'),null);
        await p.keyboard.press('Shift');
        assert.equal(await selected.getAttribute('data-card-key'),'');
        await first.click();
    }else{
        const touch={pointerType:'touch',pointerId:7,isPrimary:true,button:0};
        await first.dispatchEvent('pointerdown',touch);
        assert.equal(await first.getAttribute('data-card-press'),'');
        assert.match((await appearance()).shadow,/inset/);
        await first.dispatchEvent('pointercancel',touch);
        assert.equal(await first.getAttribute('data-card-press'),null);
        assert.equal(await p.locator('[name=service_id]:checked').inputValue(),'visit-1');
        await first.tap();
        assert.equal(await first.getAttribute('data-card-hover'),null);
        assert.equal(await first.getAttribute('data-card-press'),null);
    }
    assert.ok(await first.locator('input').isChecked());
    assert.match((await appearance()).shadow,/inset/);
    await p.locator('#book-calendar').press('Enter');
    await step(2);
    await p.locator('button[data-date]:enabled').first().waitFor();
    await p.locator('#book-next-month').press('Enter');
    await p.locator('button[data-date]:enabled').first().click();
    await p.locator('button[data-time]:enabled').first().click();
    await p.locator('#book-hold').press('Enter');await step(3);
    const held=Object.values(db.appointments).find(r=>r.status==='held');
    assert.equal(held.end-held.start,75*60);
    assert.match(await p.innerText('#book-countdown'),/\d+:\d\d/);
    const second=await browser.newContext({serviceWorkers:'block'});
    try{
        await second.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
        const other=await second.newPage();
        await go(other,'/book');
        const c=await other.locator('[data-booking]').evaluate(b=>JSON.parse(b.dataset.booking));
        const post=form=>second.request.post(base+'/book',{form:{_csrf:c.csrf,...form}});
        const av=await (await post({action:'availability',service_id:'visit-2'})).json();
        const times=av.slots[held.preferred_date]||[];
        assert.ok(!times.includes(held.preferred_time));
        assert.ok(!times.includes('09:30')&&!times.includes('10:00'));
        assert.equal((await post({action:'release',id:held.id})).status(),409);
        assert.equal((await post({action:'hold',service_id:'visit-2',revision:c.fees[2].revision,date:held.preferred_date,time:held.preferred_time})).status(),409);
        assert.equal((await second.request.get(base+'/book/calendar')).status(),404);
    }finally{await second.close();}
    await p.locator('#book-change-time').press('Enter');await step(2);
    assert.equal(db.appointments[held.id].status,'cancelled');
    await p.locator('button[data-date]:enabled').first().click();
    await p.locator('button[data-time]:enabled').first().click();
    await p.locator('#book-hold').press('Enter');await step(3);
    const mode=width===375?'clinic':'online';
    await p.locator('[name=visit_mode][value='+mode+']').locator('..').click();
    await p.fill('#book-details [name=name]','Sample Patient');
    await p.fill('#book-details [name=email]','sample@example.test');
    await p.fill('#book-details [name=phone]','9876543210');
    await p.check('#book-details [name=consent]');
    await p.locator('#book-review').press('Enter');await step(4);
    await p.locator('#book-edit').press('Enter');await step(3);
    await p.fill('#book-details [name=name]','Edited Patient');
    await p.locator('#book-review').press('Enter');await step(4);
    assert.match(await p.innerText('[data-book-step="4"]'),/Edited Patient/);
    assert.match(await p.innerText('#book-payment-info'),/No online payment is required/);
    assert.equal(await p.innerText('#book-confirm'),'Confirm appointment');
    await p.locator('#book-confirm').press('Enter');await step(5);
    const row=Object.values(db.appointments).find(r=>r.status==='confirmed');
    assert.equal(row.visit_mode,mode);assert.equal(row.fee_minor,100000);
    assert.equal(row.name,'Edited Patient');assert.ok((await p.innerText('#book-reference')).includes(row.id));
    assert.ok(Object.values(db.mail_queue).some(m=>m.type==='appointment_confirmed' && m.status==='failed'),
        'Missing SMTP must be recorded without losing the booking');
    await p.reload();await step(5);
    assert.match(await p.innerText('#book-notification'),/delivery has not been confirmed/);
    const calendarLink=await p.locator('[data-visit-link][download]').getAttribute('href');
    assert.ok(calendarLink.endsWith('?visit='+row.id));
    const ics=await p.request.get(new URL(calendarLink,base).href);
    assert.equal(ics.status(),200);assert.match(await ics.text(),/BEGIN:VEVENT[\s\S]+DTSTART:\d{8}T\d{6}Z/);
    await p.context().addCookies([{name:'client_fixture',value:customer,url:base}]);
    await go(p,'/account/intake?visit='+row.id);
    const intake=p.locator('form[action="/account/intake"]');
    await intake.locator('#intake-notes').fill('Synthetic private notes');
    await intake.locator('[name=consent]').check();
    await dim(p);
    const [saved]=await Promise.all([
        p.waitForResponse(r=>r.url().endsWith('/account/intake')&&r.request().method()==='POST'),
        intake.locator('button').press('Enter')
    ]);
    assert.equal(saved.status(),302);
    await p.waitForLoadState('load');
    assert.equal(db.appointments[row.id].intake.notes,'Synthetic private notes');
    await go(p,'/book');await p.locator('#book-restart').press('Enter');await step(1);
    stage('paid booking');
    const setup=await browser.newContext();
    await setup.addCookies([{name:'owner_fixture',value:owner,url:base}]);
    assert.equal(await (await setup.request.post(base+'/admin/integrations')).text(),'ready');
    await setup.close();
    settings.consultation_fees[0].payment_enabled=true;
    await p.route('https://sdk.cashfree.com/js/v3/cashfree.js',r=>r.fulfill({contentType:'text/javascript',
        body:'window.Cashfree=({mode})=>({checkout:async()=>mode==="sandbox"?{paymentDetails:{}}:{}})'}));
    await go(p,'/book');
    const terms=p.locator('#book-terms');
    assert.match(await terms.innerText(),/INR 1,000 · Pay online to confirm/);
    await p.locator('.booking-card').nth(1).click();
    assert.match(await terms.innerText(),/INR 700 · No online payment required/);
    await first.click();
    assert.match(await terms.innerText(),/INR 1,000 · Pay online to confirm/);
    assert.doesNotMatch(await p.innerText('.booking'),/no online payment/i);
    // Reprice existing services and require payment for every new visit.
    const prices=[500,300,250];
    settings.consultation_fees.forEach((fee,index)=>{
        fee.amount_minor=prices[index]*100;
        fee.payment_enabled=true;
    });
    await go(p,'/book');
    for(const [index,price] of prices.entries()){
        await p.locator('.booking-card').nth(index).click();
        assert.equal(await terms.innerText(),'INR '+price+' · Pay online to confirm');
        assert.doesNotMatch(await p.innerText('.booking'),/no online payment/i);
    }
    await p.locator('#book-calendar').press('Enter');
    await p.locator('button[data-date]:enabled').last().click();
    await p.locator('button[data-time]:enabled').last().click();
    await p.locator('#book-hold').press('Enter');
    await p.locator('[name=visit_mode][value=online]').check();
    await p.fill('#book-details [name=name]','Sample Patient');
    await p.fill('#book-details [name=email]','sample@example.test');
    await p.fill('#book-details [name=phone]','9876543210');
    await p.check('#book-details [name=consent]');
    await p.locator('#book-review').press('Enter');
    await step(4);
    assert.match(await p.innerText('#book-payment-info'),/Payment is required/);
    assert.match(await p.innerText('#book-confirm'),/Continue to payment/);
    assert.doesNotMatch(await p.innerText('.booking'),/no online payment/i);
    await p.locator('#book-confirm').press('Enter');
    await p.locator('#book-checkout:visible').waitFor({timeout:7000});
    assert.match(await p.innerText('#book-payment-info'),/Complete payment/);
    assert.doesNotMatch(await p.innerText('.booking'),/no online payment/i);
    const pending=Object.values(db.appointments).find(r=>r.status==='payment_pending');
    assert.ok(pending);assert.equal((await p.request.get(base+'/book/calendar')).status(),404);
    assert.equal(pending.service_id,'visit-2');
    assert.equal(pending.fee_minor,25000);
    assert.equal(db.appointments[row.id].fee_minor,100000,'prior confirmations keep their original fee');
    fs.writeFileSync(path.join(tmp,'fake-visit'),pending.id);
    fs.writeFileSync(path.join(tmp,'fake-state'),'active');
    await p.locator('#book-checkout').press('Enter');
    await p.locator('[data-pay]:visible').waitFor();
    await dim(p);
    assert.equal(db.appointments[pending.id].status,'payment_pending');
    fs.writeFileSync(path.join(tmp,'fake-state'),'paid');
    await p.locator('[data-pay]').press('Enter');
    await p.locator('[data-book-step="5"]:visible').waitFor();
    assert.equal(db.appointments[pending.id].status,'confirmed');
    assert.equal(db.appointments[pending.id].payment.status,'captured');
    // Render the exception path after a simulated late provider callback.
    db.appointments[pending.id].status='payment_review';
    await go(p,'/book');
    assert.equal(await p.locator('#book-confirmed').innerText(),'Payment needs review');
    assert.ok(await p.locator('#book-contact').isVisible());
    assert.ok(await p.locator('[data-visit-link][download]').isHidden());
    await p.locator('#book-restart').press('Enter');await step(1);
    if(width===375){
        stage('verification without credentials');
        settings.booking_schedule.verification='whatsapp';
        await go(p,'/book');
        await p.locator('#book-calendar').press('Enter');
        await p.locator('button[data-time]:enabled').first().click();
        await p.locator('#book-hold').press('Enter');
        await p.fill('#book-details [name=email]','test@example.test');
        await p.fill('#book-details [name=phone]','9876543210');
        await p.locator('#book-send-code').press('Enter');
        await p.locator('#book-error:visible').waitFor();
        assert.match(await p.innerText('#book-error'),/verification is unavailable/);
        await p.locator('#book-change-time').press('Enter');await step(2);
    }
    await p.context().clearCookies();
    assert.equal((await p.request.get(base+'/book/calendar?visit='+row.id)).status(),404);
    await p.context().addCookies([{name:'client_fixture',value:customer,url:base}]);
    await go(p,'/account/intake?visit='+row.id);
    assert.equal(await p.inputValue('#intake-notes'),'Synthetic private notes');
    await p.context().clearCookies();
    await p.context().addCookies([{name:'owner_fixture',value:owner,url:base}]);
    await go(p,'/admin/appointments');await dim(p);assert.match(await p.innerText('body'),/Edited Patient/);
    console.log(width,'PASS five steps, conflict, review, calendar, intake, simulated payment and admin');
};
