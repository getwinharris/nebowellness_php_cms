const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {render, root, alpha, state} = require('../fixtures/site-profile-data.cjs');

const origin = 'https://profile-fixture.test';
const [first, second, removed] = ['+12025550101', '+12025550102', '+12025550103'];
const templates = {
    general: 'Hello, I have a question for your team.',
    fees: 'Hello, I would like help with fees or payment.',
    consultation: 'Hello, I would like help requesting a consultation.',
    programmes: 'Hello, I would like help choosing a programme.',
    support: 'Hello, I would like help with a support request.',
};
const destination = (number, topic) => 'https://wa.me/' + number.slice(1) + '?text=' + encodeURIComponent(templates[topic]);
const label = 'Continue on WhatsApp';
const stale = 'https://wa.me/' + removed.slice(1) + '?text=PRIVATE_OLD_TEXT';
const history = {
    question:'PRIVATE_HISTORY_QUESTION', response:{
        response_mode:'model_direct', reply:'PRIVATE_HISTORY_REPLY',
        actions:[
            {type:'whatsapp',label,path:stale},
            {type:'whatsapp',label,path:stale,topic:'fees'},
            {type:'whatsapp',label,topic:'PRIVATE_UNKNOWN_TOPIC'},
            {type:'navigate',label:'Contact',path:'/contact'},
        ],
    },
};

async function exercise(browser, width, selected, outcome) {
    const touch = width < 500;
    const context = await browser.newContext({
        viewport:{width,height:width === 320 ? 568 : 844},hasTouch:touch,serviceWorkers:'block',
    });
    try {
        const page = await context.newPage();
        page.setDefaultTimeout(5000);
        const campaigns = outcome !== 'revoked';
        const settings = {site_profile:state(alpha), clinic_whatsapp:[first,second], module_campaigns:campaigns?'1':'0'};
        if (selected !== undefined) settings.support_whatsapp = selected;
        // Request the PHP session history on opening. No real session or external provider is used.
        const html = render('/contact', settings).replace('data-has-turns="0"', 'data-has-turns="1"');
        const errors = [], external = [], checks = [];
        let histories = 0, questions = 0;
        page.on('pageerror', error => errors.push(error.message));
        // Intercept the entire context, including popups and the final, deliberately activated link.
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== origin) {
                external.push([request.method(),request.url(),request.postData(),request.headers().referer ?? null]);
                return route.fulfill({contentType:'text/html',body:'<title>Intercepted destination</title>'});
            }
            if (url.pathname === '/contact') return route.fulfill({contentType:'text/html',body:html});
            if (url.pathname === '/support/ask') {
                const data = new URLSearchParams(request.postData());
                if (data.get('conversation_action') === 'history') {
                    histories++;
                    return route.fulfill({json:{conversation:'a'.repeat(32),turns:[history]}});
                }
                if (data.get('intent') === 'handoff') {
                    checks.push([request.method(),url.search,[...data.entries()].sort()]);
                    if (outcome === 'redirect') return route.fulfill({status:302,headers:{location:'https://outside.test/recheck'}});
                    if (outcome === 'revoked') return route.fulfill({status:409,json:{error:'Unavailable'}});
                    const target = destination(outcome === 'changed' ? first : selected ?? first,'support');
                    return route.fulfill({json:{url:outcome === 'tampered' ? target + 'PRIVATE_APPEND' : target}});
                }
                questions++;
                return route.fulfill({json:{response_mode:'model_direct',reply:'PRIVATE_CURRENT_REPLY',actions:[
                    {type:'whatsapp',label,topic:'consultation'},
                    ...(!campaigns ? [{type:'whatsapp',label,topic:'programmes'}] : []),
                    {type:'whatsapp',label,path:stale},
                ]}});
            }
            const file = path.join(root,url.pathname);
            if (file.startsWith(root + '/assets/') && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({path:file});
            return route.fulfill({status:404,body:''});
        });
        await page.goto(origin + '/contact');
        const activate = locator => touch ? locator.tap() : locator.press('Enter');
        const panel = page.locator('#support-panel');
        const toggle = panel.locator('#support-whatsapp-toggle');
        const review = panel.locator('#support-whatsapp-review');
        const topic = panel.locator('#support-whatsapp-topic');
        const preview = panel.locator('#support-whatsapp-message');
        const actions = panel.locator('.support-whatsapp-action');
        const input = panel.locator('#support-message');
        await activate(page.locator('.support-fab'));
        await panel.getByText('PRIVATE_HISTORY_REPLY', {exact:false}).waitFor();
        assert.equal(histories,1);
        assert.equal(await panel.locator('.support-actions a[href="/contact"]').count(),1);
        assert.equal(await panel.locator('a[href*="wa.me"]').count(),0,'Old transcripts cannot supply a direct link');
        await input.fill('PRIVATE_CURRENT_QUESTION');
        await activate(panel.locator('.support-panel__compose button[type=submit]'));
        await panel.getByText('PRIVATE_CURRENT_REPLY', {exact:false}).waitFor();
        assert.equal(questions,1);
        assert.equal(await panel.locator('a[href*="wa.me"]').count(),0);
        assert.doesNotMatch(await panel.innerHTML(),/PRIVATE_OLD_TEXT|PRIVATE_UNKNOWN_TOPIC|12025550103/);
        assert.deepEqual(external,[]);
        assert.deepEqual(checks,[]);
        if (outcome === 'off') {
            assert.equal(await actions.count(),0);
            assert.equal(await toggle.count(),0);
            assert.equal(await review.count(),0);
            assert.ok(await page.locator('main a[href="https://wa.me/12025550101"]').count(),'Contact channels remain independent');
        } else {
            assert.deepEqual(await actions.evaluateAll(nodes=>nodes.map(n=>[n.type,n.dataset.topic])),[
                ['button','fees'],['button','consultation'],
            ]);
            await input.fill('PRIVATE_UNSENT_DRAFT');
            const checkReview = async key => {
                assert.ok(await review.isVisible());
                assert.equal(await topic.inputValue(),key);
                assert.equal((await preview.innerText()).trim(),templates[key]);
                assert.doesNotMatch(await review.innerHTML(),/PRIVATE_|12025550103/);
                assert.equal(await input.inputValue(),'PRIVATE_UNSENT_DRAFT');
                assert.equal(await panel.evaluate(e=>e.scrollWidth-e.clientWidth),0);
                assert.equal(await review.evaluate(e=>e.scrollWidth-e.clientWidth),0);
                assert.deepEqual(external,[]);
                assert.deepEqual(checks,[]);
            };
            assert.ok(await review.isHidden());
            await activate(toggle);
            await checkReview('general');
            assert.ok(await topic.evaluate(e=>document.activeElement===e));
            assert.equal(await topic.locator('option[value=programmes]').count(),campaigns ? 1 : 0);
            if (campaigns) {
                await topic.selectOption('programmes');
                await checkReview('programmes');
            }
            await activate(panel.locator('#support-whatsapp-cancel'));
            assert.ok(await review.isHidden());
            assert.ok(await toggle.evaluate(e=>document.activeElement===e));
            await activate(actions.first());
            await checkReview('fees');
            await page.keyboard.press('Escape');
            assert.ok(await panel.isVisible() && await review.isHidden());
            assert.ok(await actions.first().evaluate(e=>document.activeElement===e));
            await activate(actions.last());
            await checkReview('consultation');
            await topic.selectOption('support');
            await checkReview('support');
            const open = panel.locator('#support-whatsapp-open');
            assert.equal(await open.getAttribute('type'),'button');
            await activate(open);
            if (outcome === 'allowed') {
                const target = destination(selected ?? first,'support');
                await page.waitForURL(target);
                assert.deepEqual(external,[['GET',target,null,null]],'Only the exact reviewed message can leave, without a referrer');
            } else {
                await panel.locator('#support-whatsapp-error').waitFor();
                assert.equal(page.url(),origin+'/contact');
                assert.deepEqual(external,[]);
                assert.equal(await input.inputValue(),'PRIVATE_UNSENT_DRAFT');
            }
            assert.deepEqual(checks,[['POST','',[['_csrf','fixture-token'],['intent','handoff'],['topic','support']]]]);
            assert.equal(questions,1,'Review must not submit the chat composer');
        }
        assert.deepEqual(errors,[]);
        console.log('PASS Support handoff',width,selected===undefined?'legacy':outcome);
    } finally { await context.close(); }
}

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const scenario of [
            [1440,second,'allowed'], [375,undefined,'allowed'], [390,second,'changed'],
            [320,second,'revoked'], [744,second,'tampered'], [743,'','off'],
            [390,removed,'off'], [375,'invalid','off'], [1440,second,'redirect'],
        ]) await exercise(browser,...scenario);
    } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
