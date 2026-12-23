// Synthetic PHP chat pages and native registry results. Never contact a model or use a real session.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname,'../..'), origin = 'https://nebo-fixture.test';
const env = {PATH:process.env.PATH,BAPX_TEST_MODE:'1',APP_URL:origin,BAPX_MYSQL_HOST:'127.0.0.1',
    BAPX_MYSQL_PORT:'1',BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'};
const fixture = (name,...args) => execFileSync('php',['tests/fixtures/'+name+'.php',...args],{cwd:root,env,encoding:'utf8'});
const {results} = JSON.parse(fixture('public-webmcp'));
const catalogue = new Map([
    ['/api/v1/public/programmes',results.published_programmes],
    ['/api/v1/public/consultation-fees',results.published_consultation_fees],
    ['/api/v1/public/practitioners',results.published_practitioners],
    ['/api/v1/public/programmes/coaching',results.published_programme_detail],
    ['/api/v1/public/programmes/coaching/form',results.published_programme_form],
]);

async function exercise(browser, role, width, mode='on') {
    const owner = role==='admin', surface = owner ? 'admin' : 'support', touch = width<600;
    const url = owner ? '/admin/agent' : '/support';
    const html = fixture('a2ui-chat-view',surface,mode==='on'?role:mode);
    const page = await browser.newPage({viewport:{width,height:844},hasTouch:touch,serviceWorkers:'block',
        reducedMotion:'reduce',javaScriptEnabled:mode!=='nojs'});
    page.setDefaultTimeout(4500);
    const errors=[], reads=[];
    let attempts=0, failure='', answerGate;
    page.on('pageerror',error=>errors.push(error.message));
    await page.context().addCookies([{name:'fixture',value:'private',url:origin}]);
    await page.route('**/*',async route=>{
        const req=route.request(), target=new URL(req.url());
        if (target.origin!==origin) return route.abort();
        if (target.pathname===url) return route.fulfill({contentType:'text/html',body:html});
        if (target.pathname===url+'/ask') {
            attempts++;
            if (!owner && attempts === 2) {
                return route.fulfill({json:{response_mode:'model_direct',memory:'none',reply:'Account panel below.',
                    tickets:[{id:'f'.repeat(32),status:'answered',reply:'<img src=x onerror=alert(1)> Staff update'}]}});
            }
            if (owner && attempts > 1) {
                if (answerGate) await answerGate;
                return route.fulfill({json:{response_mode:'model_direct',answer:'Reply ' + attempts + '. ' + 'Content. '.repeat(240)}});
            }
            return route.fulfill({status:503,json:{error:'Synthetic provider unavailable',response_mode:'unavailable'}});
        }
        if (target.pathname.startsWith('/api/v1/public/')) {
            const key=target.pathname;
            reads.push(key);
            assert.ok(catalogue.has(key));
            assert.deepEqual([req.method(),target.search,req.postData(),await req.headerValue('cookie'),
                await req.headerValue('referer'),await req.headerValue('authorization')],['GET','',null,null,null,null]);
            if (failure==='offline') return route.abort('internetdisconnected');
            if (failure==='invalid') return route.fulfill({json:{...catalogue.get(key),url:'/admin/agent'}});
            if (failure==='empty') return route.fulfill({json:{practitioners:[]}});
            if (failure==='disabled') return route.fulfill({status:404,json:{error:'Unavailable'}});
            if (failure==='no-fee') return route.fulfill({json:{...catalogue.get(key),programme_fee_paise:null,email_verification_required:true}});
            return route.fulfill({json:catalogue.get(key)});
        }
        if (target.pathname==='/mcp' || target.pathname==='/openapi.json' || req.method()!=='GET') errors.push(target.pathname);
        const file=path.join(root,target.pathname);
        return file.startsWith(root+'/assets/') && fs.existsSync(file) && fs.statSync(file).isFile()
            ? route.fulfill({path:file}) : route.abort();
    });
    const activate = target=>touch ? target.tap() : target.press('Enter');
    const directory = page.locator(owner?'#agent-directory':'#support-directory');
    const records = directory.locator('.chat-directory__records');
    const topic = name=>activate(directory.locator('[data-directory="'+name+'"]'));
    const action = name=>activate(records.getByRole('button',{name,exact:true}));
    const snapshot = async name=>{
        if (process.env.CHAT_SCREENSHOTS && mode==='on') {
            const frame = page.locator(owner?'.agent-shell':'#support-panel');
            await frame.screenshot({path:path.join(process.env.CHAT_SCREENSHOTS,role+'-'+width+'-'+name+'.png')});
        }
    };
    try {
        await page.goto(origin+url);
        assert.equal(await page.locator('script[src*="public-webmcp"]').count(),0);
        if (mode==='nojs') {
            assert.ok(await page.locator(owner?'.agent-workflows a[href="/admin/therapy"]':'.support-page a[href="/contact#contact-form"]').first().isVisible());
            assert.ok(await directory.isHidden());
            assert.equal(reads.length+attempts,0);
            return;
        }
        if (!owner) await activate(page.locator('#support-page-launch'));
        const input=page.locator(owner?'#agent-input':'#support-message');
        const send=page.locator(owner?'#agent-submit':'.support-panel__compose button');
        const toggle=page.locator('#agent-directory-toggle');
        const draft='Keep this draft';
        if (!owner) assert.equal(await page.locator('.support-panel__handoff').count(),role==='customer'?1:0);
        await input.fill(draft);
        if (owner) await activate(toggle);
        assert.equal(reads.length+attempts,0);
        if (mode==='off') {
            assert.equal(await directory.locator('[data-directory="programmes"]').count(),0);
            await topic('fees');
            await records.getByText(/INR 500/).waitFor();
            assert.deepEqual(reads,['/api/v1/public/consultation-fees']);
            return;
        }
        await topic('fees');
        await records.getByText(/INR 500/).waitFor();
        await snapshot('fees');
        await topic('practitioners');
        await records.getByText('Alex Example').waitFor();
        await topic('programmes');
        await records.getByText('Team coaching',{exact:false}).waitFor();
        await action('Details');
        await records.getByText('Visible details').waitFor();
        assert.equal(await records.locator('a').getAttribute('href'),'/campaigns/coaching');
        await action('Enquiry form');
        await records.getByText(/INR 21.50/).waitFor();
        assert.match(await records.innerText(),/Name, Email/);
        assert.equal(await records.locator('a').getAttribute('href'),'/campaigns/coaching#campaign-enquiry');
        assert.equal(await records.locator('input,form,textarea,[contenteditable]').count(),0);
        assert.equal(await input.inputValue(),draft);
        assert.equal(attempts,0);
        assert.deepEqual(new Set(reads),new Set(catalogue.keys()));
        const cta=records.locator('.chat-directory__open');
        assert.equal(await cta.getAttribute('target'),'_blank');
        const ctaBox = await cta.boundingBox();
        const container = await page.locator(owner?'#agent-directory':'#support-log').boundingBox();
        assert.ok(ctaBox.height>=44 && ctaBox.y>=container.y && ctaBox.y+ctaBox.height<=container.y+container.height,
            JSON.stringify({ctaBox,container}));
        await page.keyboard.press('Tab');
        assert.ok(await cta.evaluate(el=>document.activeElement===el),'Tab reaches the validated handoff');
        await snapshot('form');
        assert.equal(await directory.evaluate(el=>el.scrollWidth-el.clientWidth),0);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
        const box=await send.boundingBox();
        assert.ok(box.height>=44 && box.y+box.height<=844,JSON.stringify(box));
        await action('Back to programmes');
        failure='invalid';
        await action('Enquiry form');
        await records.getByText('Try again',{exact:true}).waitFor();
        assert.equal(await records.locator('a[href^="/admin"]').count(),0);
        failure='no-fee';
        await action('Try again');
        await records.getByText(/Verify your email/).waitFor();
        assert.doesNotMatch(await records.innerText(),/free|INR/i);
        failure='disabled';
        await topic('programmes');
        await topic('programmes');
        await records.getByText('Try again',{exact:true}).waitFor();
        assert.equal(await records.locator('li').count(),0);
        failure='offline';
        await topic('fees');
        await records.getByText('Try again',{exact:true}).waitFor();
        failure='empty';
        await topic('practitioners');
        await records.getByText('No entries are published.').waitFor();
        failure='';
        if (owner) {
            await page.keyboard.press('Escape');
            assert.ok(await directory.isHidden());
            assert.ok(await toggle.evaluate(el=>el===document.activeElement));
        }
        await activate(send);
        await page.getByText('Synthetic provider unavailable',{exact:false}).waitFor();
        const error = page.locator(owner ? '.agent-event--error' : '.support-event--error');
        assert.equal(await error.getAttribute('role'),'alert');
        assert.equal(await error.locator('.agent-avatar, .agent-bubble, .support-message').count(),0);
        if (owner) {
            assert.equal(await page.locator('.agent-row--error .agent-avatar').count(),0);
            await input.fill(draft);
            await activate(toggle);
        }
        await topic('fees');
        await records.getByText(/INR 500/).waitFor();
        assert.equal(await input.inputValue(),draft);
        assert.equal(attempts,1);
        if (owner) {
            await activate(page.locator('#agent-directory-close'));
            assert.ok(await page.locator('.agent-retry').isVisible());

            // Returning to a long conversation must reveal a reply that arrived behind the directory.
            await input.fill('First long answer');
            await activate(send);
            const log = page.locator('#agent-messages');
            await log.getByText(/Reply 2/).first().waitFor();
            let release;
            answerGate = new Promise(resolve => { release=resolve; });
            await input.fill('Second long answer');
            await activate(send);
            await page.locator('#agent-messages[aria-busy=true]').waitFor();
            await input.fill(draft);
            await activate(toggle);
            await topic('fees');
            await records.getByText(/INR 500/).waitFor();
            release();
            await page.locator('#agent-messages:not([aria-busy])').waitFor({state:'attached'});
            assert.ok(await directory.locator('[data-directory=fees]').evaluate(el=>el===document.activeElement));
            await activate(page.locator('#agent-directory-close'));
            assert.equal(await input.inputValue(),draft);
            const reply = await log.getByText(/Reply 3/).first().boundingBox();
            const frame = await log.boundingBox();
            assert.ok(reply.y >= frame.y && reply.y < frame.y + frame.height - 20, JSON.stringify({reply,frame}));
        } else {
            await input.fill('My support tickets');
            await activate(send);
            await page.locator('#support-log').getByText(/Account panel below/).waitFor();
            const tickets=page.locator('.support-ticket-results');
            assert.equal(await tickets.count(),role==='customer'?1:0);
            if (role==='customer') {
                assert.equal(await tickets.locator('code').textContent(),'f'.repeat(32));
                assert.equal(await tickets.locator('p').textContent(),'<img src=x onerror=alert(1)> Staff update');
                assert.equal(await tickets.locator('img,script,[onerror]').count(),0);
                assert.equal(await page.locator('.support-message .support-ticket-results').count(),0);
                assert.ok(await tickets.evaluate(node=>node.scrollWidth<=node.clientWidth));
                await snapshot('tickets');
            }
        }
        assert.deepEqual(errors,[]);
    } finally { await page.close(); }
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try {
        for (const width of [375,390,1440]) for (const role of ['guest','customer','admin']) {
            await exercise(browser,role,width);
            console.log('PASS public reads, drafts, offline and provider failure',role,width);
        }
        for (const role of ['guest','admin']) for (const mode of ['off','nojs']) {
            await exercise(browser,role,375,mode);
            console.log('PASS',role,mode);
        }
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
