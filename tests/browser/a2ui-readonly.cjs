const { chromium }=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const fixture=surface=>execFileSync('php',[path.join(root,'tests/fixtures/a2ui-chat-view.php'),surface],{
    encoding:'utf8',env:{...process.env,BAPX_TEST_MODE:'1',APP_URL:'http://nebo-fixture.test'}
});
const html={support:fixture('support'),admin:fixture('admin')};
const message={version:'1.0',createSurface:{
    catalogId:'https://bapx.in/schemas/bapxcms/a2ui/1.0/catalog',surfaceId:'records_0123456789abcdef',
    components:[
        {id:'root',component:'Stack',direction:'vertical',children:['card']},
        {id:'card',component:'Card',title:'Fixture retrieved records',children:['metric','text']},
        {id:'metric',component:'Metric',label:'Sample requests',value:'12'},
        {id:'text',component:'Text',text:'<img src=x onerror=alert(1)> '+('Longword'.repeat(28))},
    ]
}};
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        for(const surface of ['support','admin']) for(const width of [1440,375,390]) {
            const page=await browser.newPage({viewport:{width,height:900},hasTouch:width<744,serviceWorkers:'block'});
            const errors=[];page.on('pageerror',e=>errors.push(e.message));
            let sent=0, releaseReply;
            const ownerTurns=[];
            const delayedReply=new Promise(resolve=>{ releaseReply=resolve; });
            const pagePath=surface==='support'?'/support':'/admin/agent';
            const askPath=surface==='support'?'/support/ask':'/admin/agent/ask';
            await page.route('**/*',async route=>{
                const url=new URL(route.request().url());
                if(url.hostname!=='nebo-fixture.test')return route.abort();
                if(url.pathname===pagePath)return route.fulfill({contentType:'text/html',body:html[surface]});
                if(url.pathname===askPath&&route.request().method()==='POST'){
                    sent++;
                    if(surface==='admin'){
                        const form=new URLSearchParams(route.request().postData());
                        ownerTurns.push([form.get('turn_id'), form.get('message')]);
                        if(sent===4)return route.fulfill({json:{response_mode:'model_with_retrieval',sources:['/admin'],a2ui:message}});
                        if(sent===6)return route.fulfill({json:{response_mode:'unavailable',answer:'Stale answer',a2ui:message}});
                        if(sent===8)return route.fulfill({json:{draft:{mode:'generated'},a2ui:message}});
                        if(sent===9)return route.fulfill({json:{response_mode:'application_action',answer:' '}});
                        if(sent===7)return route.fulfill({json:{draft:{mode:'manual',kind:'blog',action:'/admin/blog/save',fields:[]}}});
                    }
                    if(surface==='support' && sent===3) {
                        await delayedReply;
                        return route.fulfill({json:{response_mode:'model_direct',reply:'Long answer. '.repeat(200)}});
                    }
                    const payload=surface==='support'?{reply:'Fixture text answer'}:{answer:'Fixture text answer'};
                    payload.response_mode='model_with_retrieval';
                    payload.answer_model='gemma-4-26b-a4b-it';
                    payload.sources=surface==='admin'
                        ? ['/admin/contact-submissions','/admin/contact-submissions','/logout','//example.test','/admin/settings/save']
                        : ['/contact','/logout','//example.test'];
                    payload.a2ui=(sent===1||sent===5)?message:{...message,version:'0.8'};
                    return route.fulfill({contentType:'application/json',body:JSON.stringify(payload)});
                }
                if(/^\/assets\/[a-zA-Z0-9_/.\-]+$/.test(url.pathname)){
                    const file=path.join(root,url.pathname);
                    if(file.startsWith(root+'/assets/')&&fs.existsSync(file)&&fs.statSync(file).isFile())
                        return route.fulfill({path:file});
                }
                return route.fulfill({status:404,body:''});
            });
            await page.goto('http://nebo-fixture.test'+pagePath);
            if(surface==='support')await page.locator('.support-fab').click();
            const input=page.locator(surface==='support'?'#support-message':'#agent-input');
            const button=page.locator(surface==='support'?'#support-form button[type=submit]':'#agent-submit').first();
            await input.fill('Fixture records');
            await button.click();
            const card=page.locator('.a2ui-card');
            await card.waitFor({state:'visible'});
            assert.match(await card.innerText(),/Sample requests/);
            assert.match(await card.innerText(),/<img src=x onerror=alert\(1\)>/);
            assert.equal(await card.locator('img,script,[onerror]').count(),0);
            const dimensions=await card.evaluate(el=>({client:el.clientWidth,scroll:el.scrollWidth}));
            assert.ok(dimensions.scroll<=dimensions.client+2,JSON.stringify(dimensions));
            if(width<=390)assert.ok(dimensions.client>=230,JSON.stringify(dimensions));
            if (surface==='admin') {
                const log=page.locator('#agent-messages');
                const start=await log.evaluate(el=>el.querySelector('.agent-row:last-child').getBoundingClientRect().top-el.getBoundingClientRect().top);
                assert.ok(start>=-1,'The start of the reply must remain visible');
                assert.deepEqual(await log.locator('a').evaluateAll(links=>links.map(a=>a.getAttribute('href'))),['/admin/contact-submissions']);
                const jump=page.getByRole('button',{name:'Read latest reply'});
                await jump.focus();
                await jump.press('Enter');
                assert.ok(await page.evaluate(()=>document.activeElement.matches('.agent-bubble--bot')));
            }
            assert.ok(await page.getByText('Answered by gemma-4-26b-a4b-it',{exact:true}).first().isVisible());
            const summary=page.locator('.agent-records summary');
            const source=page.locator(surface==='admin'?'.agent-result-links a':'.support-turn a');
            assert.equal(await source.count(),1);
            assert.ok((await summary.boundingBox()).height>=44);
            await summary.press('Enter');
            assert.ok(await card.isHidden() && await source.isVisible());
            assert.ok(await page.getByText('Fixture text answer',{exact:false}).first().isVisible());
            assert.ok(await summary.evaluate(el=>document.activeElement===el));
            await page.keyboard.press('Tab');
            assert.ok(await source.evaluate(el=>document.activeElement===el));
            if(width<744)await summary.tap();
            else await summary.press('Space');
            assert.ok(await card.isVisible());
            assert.equal(sent,1,'Record disclosures must remain local');
            await input.fill('Malformed surface');
            await button.click();
            await page.waitForFunction(()=>document.body.innerText.split('Fixture text answer').length>=3);
            assert.equal(await page.locator('.a2ui-card').count(),1);
            assert.equal(await summary.count(),1,'Malformed surfaces leave no empty disclosure');
            if (surface==='support') {
                const log=page.locator('#support-log');
                const open=page.locator('#support-page-launch');
                await input.fill('Long reply while closed');
                const sentRequest=page.waitForRequest(r=>new URL(r.url()).pathname===askPath);
                await input.press('Control+Enter');
                await sentRequest;
                await page.keyboard.press('Escape');
                assert.equal(await log.isVisible(),false);
                releaseReply();
                await page.waitForFunction(()=>document.getElementById('support-log').textContent.includes('Long answer.'));
                await open.click();
                const top=await log.evaluate(el=>el.querySelector('.support-turn:last-child .support-message:not(.support-message--customer)').getBoundingClientRect().top-el.getBoundingClientRect().top);
                assert.ok(top>=-1 && top<20,'An unread reply should open at its first line');
                const position=await log.evaluate(el=>{el.scrollTop+=100;return el.scrollTop});
                await page.keyboard.press('Escape');
                assert.equal(await page.evaluate(()=>document.activeElement.id),'support-page-launch');
                await open.click();
                assert.equal(await log.evaluate(el=>el.scrollTop),position,'Preserve the reading position on reopen');
            } else {
                await page.route('**/assets/agent-status.js*',route=>route.abort());
                await page.reload();
                assert.equal(await page.evaluate(()=>typeof window.AgentRequestStatus),'undefined');
                await input.fill('Without progress indicator');
                await button.click();
                await page.getByText('Fixture text answer',{exact:true}).first().waitFor();
                assert.equal(await button.isEnabled(),true);
                assert.equal(await page.locator('#agent-clear').isEnabled(),true);
                assert.equal(sent,3);
                await input.fill('Incomplete response');
                await button.click();
                const retry=page.getByRole('button',{name:'Retry request'});
                await retry.waitFor();
                const last=page.locator('#agent-messages .agent-row').last();
                assert.equal(await last.locator('.agent-avatar, .agent-bubble').count(),0);
                assert.ok(await last.locator('.agent-event--error[role=alert]').isVisible());
                assert.equal(await last.locator('.agent-records, .agent-result-links, .crm-muted').count(),0);
                assert.match(await page.locator('.agent-composer__status').innerText(),/failed/);
                await input.fill('Keep this new draft');
                await retry.press('Enter');
                await card.waitFor();
                assert.equal(await input.inputValue(),'Keep this new draft');
                assert.ok(ownerTurns[3][0] && ownerTurns[3][1]==='Incomplete response');
                assert.deepEqual(ownerTurns[4],ownerTurns[3]);
                assert.equal(await retry.count(),0);
                await button.click();
                await retry.waitFor();
                assert.doesNotMatch(await last.innerText(),/Stale answer/);
                assert.equal(await card.count(),1);
                await input.fill('Manual draft');
                await button.click();
                await last.locator('.agent-draft__form').waitFor();
                assert.equal(await last.locator('.agent-avatar, .agent-bubble').count(),0);
                assert.ok(await last.locator('.agent-event--workflow').isVisible());
                assert.match(await page.locator('.agent-composer__status').innerText(),/Manual form ready/);
                for (const text of ['Malformed draft','Empty action']) {
                    await input.fill(text);
                    await button.click();
                    await last.locator('.agent-retry').waitFor();
                    assert.equal(await last.locator('.agent-records,form,.crm-muted').count(),0);
                }
                assert.equal(sent,9);
            }
            assert.equal(errors.length,0,errors.join('; '));
            console.log(JSON.stringify({surface,width,dimensions,accepted:'pass',malformedFallback:'pass',errors}));
            await page.close();
        }
    }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
