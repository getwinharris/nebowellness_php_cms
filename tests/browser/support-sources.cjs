// Exercise fresh and restored chat destinations without an external provider or a live account.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {render, root, alpha, state} = require('../fixtures/site-profile-data.cjs');

const origin = 'https://profile-fixture.test';
const action = path => ({type:'navigate',label:'Visit ' + path,path});
const answer = {
    response_mode:'model_with_retrieval', reply:'Keep this answer.',
    actions:['/contact','/#programs','/campaigns','/blog','/logout','/shop','/admin','//outside.test'].map(action),
    sources:['/book','/book?untrusted=1','/admin/campaigns','/blog/removed?x=1','/campaigns/a/b','https://outside.test',
        '/campaigns/sample-1','/blog/article-2','/contact#consultation-fees','/#team','/#team'],
};

async function exercise(browser, width, programmes, blog, booking=false) {
    // A custom menu can omit an enabled module. Link availability must not depend on its menu placement.
    let html = render('/contact', {
        id:'app_settings',site_profile:state(alpha),module_campaigns:programmes?'1':'0',module_blog:blog?'1':'0',
        site_navigation:state([{key:'about',label:'About us',visible:true,group:'',footer:true}]),
    }).replace('data-has-turns="0"', 'data-has-turns="1"');
    if (booking) html = html.replace('id="support-directory"', 'id="support-directory" data-booking-open');
    const page = await browser.newPage({viewport:{width,height:844},hasTouch:width<500,serviceWorkers:'block'});
    page.setDefaultTimeout(5000);
    const errors = [], documents = [];
    const blocked = programmes ? (blog ? '/admin' : '/blog/removed') : '/campaigns/removed';
    let replies = 0;
    page.on('pageerror', error=>errors.push(error.message));
    await page.context().route('**/*', route => {
        const req = route.request(), url = new URL(req.url());
        if (req.isNavigationRequest()) documents.push(req.url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/contact') return route.fulfill({contentType:'text/html',body:html});
        if (url.pathname === '/support/ask' && req.method() === 'POST') {
            if (new URLSearchParams(req.postData()).get('conversation_action') === 'history') {
                return route.fulfill({json:{conversation:'a'.repeat(32),turns:[{question:'Earlier question',response:answer}]}});
            }
            return route.fulfill({json:++replies===1 ? answer : {
                response_mode:'model_direct',reply:'Previous destination.',open:blocked,actions:[action(blocked)],
            }});
        }
        const file = path.join(root,url.pathname);
        if (file.startsWith(root + '/assets/') && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({path:file});
        return route.fulfill({status:404,body:''});
    });
    try {
        await page.goto(origin + '/contact');
        assert.equal(await page.locator('#primary-nav a[href="/blog"],#primary-nav a[href="/campaigns"]').count(),0);
        const activate = loc => width < 500 ? loc.tap() : loc.press('Enter');
        await activate(page.locator('.support-fab'));
        const turns = page.locator('#support-log .support-turn');
        const submit = async text => {
            await page.fill('#support-message',text);
            await activate(page.locator('.support-panel__compose button[type=submit]'));
        };
        const expected = ['/contact', ...(programmes ? ['/#programs','/campaigns'] : []), ...(blog ? ['/blog'] : []),
            ...(booking && programmes ? ['/book'] : []), ...(programmes ? ['/campaigns/sample-1'] : []), ...(blog ? ['/blog/article-2'] : []),
            '/contact#consultation-fees','/#team'];
        for (const index of [0,1]) {
            if (index) await submit('Current question');
            const turn = turns.nth(index);
            await turn.getByText('Keep this answer.',{exact:false}).waitFor();
            if (booking && programmes) assert.equal(await turn.locator('a[href="/book"]').innerText(),'Book a consultation');
            assert.deepEqual(await turn.locator('a').evaluateAll(links=>links.map(a=>a.getAttribute('href'))),expected);
        }
        await submit('Open previous destination');
        await turns.nth(2).getByText('Previous destination.',{exact:false}).waitFor();
        assert.equal(await turns.nth(2).locator('a').count(),0);
        assert.deepEqual(documents,[origin+'/contact']);
        assert.deepEqual(errors,[]);
        console.log('PASS Support actions and sources',width,{programmes,blog});
    } finally { await page.close(); }
}

(async()=>{
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const args of [[1440,false,false],[375,true,false],[390,false,true],[743,true,true],[744,false,false],[390,true,true,true],[1440,false,true,true]]) {
            await exercise(browser,...args);
        }
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
