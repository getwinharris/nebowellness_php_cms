// Run through cashfree-settings.cjs checkout, with a loopback store and a local SDK and gateway double.
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
module.exports=async function checkout({width,tmp,base,owner,customer,browser,db,setStage}) {
const state=v=>fs.writeFileSync(path.join(tmp,'fake-state'),v);
const calls=()=>fs.readFileSync(path.join(tmp,'fake-calls'),'utf8');
const errors=[];

 setStage(width+' setup');state('active');fs.writeFileSync(path.join(tmp,'fake-calls'),'');
 const start=Math.floor(Date.now()/1000)+3600;
 db.therapy_sessions={example:{id:'example',user_id:'sample',campaign_title:'Private session',status:'approved',starts_at:start,ends_at:start+3600,timezone:'Asia/Kolkata',fee_paise:123405,eligible_fee:123405,fee_description:'Private consultation',payment_status:'offered',revision:1, created_at:'2026-01-01'}};
 const row=()=>db.therapy_sessions.example;
 const opts={viewport:{width,height:844},serviceWorkers:'block',hasTouch:width<744,reducedMotion:'reduce'};
 const p=await browser.newPage(opts), a=await browser.newPage(opts);
 for(const page of [p,a]){
   page.on('pageerror',e=>errors.push(e.message));
   await page.route('**/*',r=>{
    if(r.request().url().startsWith(base+'/'))return r.continue();
    if(r.request().url()==='https://sdk.cashfree.com/js/v3/cashfree.js')return r.fulfill({contentType:'text/javascript',body:`window.Cashfree=({mode})=>({checkout:async({paymentSessionId,redirectTarget})=>{
      window.fixtureMode=mode;window.fixtureSession=paymentSessionId;
      if(window.fixtureAction==='error')throw new Error('simulated');
      if(window.fixtureAction==='success')return {paymentDetails:{status:'invented'}};
      return {};
    }})`});
    return r.abort();
   });
 }
 await a.context().addCookies([{name:'owner_fixture',value:owner,url:base}]);
 await p.context().addCookies([{name:'client_fixture',value:customer,url:base}]);
 const saved=await a.request.post(base+'/admin/integrations');
 assert.equal(await saved.text(),'ready');
 const therapy=base+'/account/therapy';
 const stamp=()=>Date.now().toString();
 const submit=async(name)=>Promise.all([p.waitForEvent('load'),p.getByRole('button',{name,exact:true}).press('Enter')]);
 const measure=async(page)=>assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 const token=async()=>p.locator('article input[name=_csrf]').first().inputValue();
 setStage(width+' offered');await p.goto(therapy);await measure(p);
 const post=await p.request.post(therapy+'/example/pay',{form:{shown_start:String(start)},maxRedirects:0});
 assert.equal(post.status(),302);assert.equal(row().payment_status,'offered');
 await p.fill('[name=customer_phone]','9876543210');
 await submit('Continue to payment');assert.equal(row().payment_status,'pending');
 assert.equal(calls(),'C');await measure(p);
 const checkout=p.locator('.account-checkout');
 assert.match(await checkout.innerText(),/Proposed time/);
 assert.match(await checkout.innerText(),/INR 1,234.05/);
 assert.match(await checkout.innerText(),/Test checkout/);
 const pay=p.locator('[data-pay]');
 setStage(width+' dismissal');await pay.press('Enter');assert.match(await p.locator('[data-status]').innerText(),/closed/);
 assert.deepEqual(await p.evaluate(()=>[window.fixtureMode,window.fixtureSession]),['sandbox','test_only_session']);
 await p.evaluate(()=>{window.fixtureAction='error'});await pay.press('Enter');
 assert.match(await p.locator('[data-status]').innerText(),/could not open/);assert.ok(await pay.isEnabled());
 setStage(width+' fake browser success pending');await p.evaluate(()=>{window.fixtureAction='success'});await submit('Open Cashfree');
 assert.equal(row().payment_status,'pending');assert.equal(calls(),'CO');
 assert.equal(await p.locator('article a[href$="/receipt"]').count(),0);
 assert.match(await p.locator('.account-feedback').innerText(),/awaiting verification/);
 const csrf=await token();const oldId=row().order_id;
 setStage(width+' resume same');await submit('Resume checkout');assert.equal(calls(),'COO');assert.equal(row().order_id,oldId);
 state('wrong');await submit('Check payment status');assert.equal(row().payment_status,'pending');assert.equal(calls(),'COOOP');
 setStage(width+' invalid signature');state('paid');
 const raw=JSON.stringify({type:'PAYMENT_SUCCESS_WEBHOOK',data:{order:{order_id:oldId},payment:{cf_payment_id:'987654321',payment_status:'SUCCESS'}}});
 const hook=async invalid=>{
     const ts=stamp();const signature=require('node:crypto').createHmac('sha256','synthetic_test_key012345678').update(ts+raw).digest('base64');
     return p.request.post(base+'/payment/therapy/cashfree/webhook/test',{data:raw,headers:{'Content-Type':'application/json','x-webhook-timestamp':ts,'x-webhook-signature':invalid?'invalid':signature}});
 };
 assert.equal((await hook(true)).status(),403);assert.equal(row().payment_status,'pending');
 setStage(width+' first valid capture');
 if(width===390){assert.equal((await hook(false)).status(),200);await p.reload();}else await submit('Check payment status');
 assert.equal(row().payment_status,'paid');assert.equal(row().status,'confirmed');assert.equal(row().revision,4);
 assert.equal(calls(),'COOOPOP');
 const rev=row().revision;
 assert.equal((await hook(false)).status(),200);assert.equal((await hook(false)).status(),200);assert.equal(row().revision,rev);
 assert.equal((await p.request.post(therapy+'/example/verify',{form:{_csrf:csrf},maxRedirects:0})).status(),303);
 assert.equal(calls(),'COOOPOP');assert.equal(row().revision,rev);
 assert.equal(await p.locator('article form').count(),0);
 setStage(width+' receipt');await p.locator('article a[href$="/receipt"]').press('Enter');await p.waitForURL(therapy+'/example/receipt');await measure(p);
 assert.match(await p.locator('.invoice-sheet').innerText(),/INR 1,234.05/);
 assert.match(await p.locator('.invoice-sheet').innerText(),/Ending in 4321/);
 assert.doesNotMatch(await p.content(),/987654321|Private consultation|Private session/);
 setStage(width+' admin');await a.goto(base+'/admin/therapy');await a.locator('#request-example summary').press('Enter');await measure(a);
 assert.match(await a.locator('#request-example').innerText(),/Test payment via Cashfree · INR 1,234.05 · Reference ending in 4321/);
 assert.doesNotMatch(await a.content(),/987654321/);
 assert.equal(errors.length,0);await p.close();await a.close();console.log(width,'PASS create, CSRF, cancel, SDK error, false SDK success pending, same-order resume, amount mismatch, signature rejection, paid',width===390?'webhook':'manual','duplicate replay, private test receipt and owner view');
};
