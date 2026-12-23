const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {render, root, alpha, state} = require('../fixtures/site-profile-data.cjs');

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const width of [1440, 744, 743, 375, 390, 320]) {
            const touch = width < 500;
            const page = await browser.newPage({viewport:{width,height:width===320?568:844},hasTouch:touch,serviceWorkers:'block'});
            const html = render('/contact', {site_profile:state(alpha),module_campaigns:width===744?'0':'1'});
            let posts = 0, invalid = false, slow = false, empty = false;
            const errors = [], requests = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', async route => {
                const req = route.request(), url = new URL(req.url());
                if (url.origin !== 'https://profile-fixture.test') return route.abort();
                if (width===390 && url.pathname === '/assets/agent-status.js') return route.abort();
                if (url.pathname === '/contact') return route.fulfill({contentType:'text/html',body:html});
                if (url.pathname === '/support/ask') {
                    posts++;
                    return route.fulfill({status:503,json:{response_mode:'unavailable',error:'Unavailable for this test.'}});
                }
                if (url.pathname.startsWith('/api/v1/public/')) {
                    requests.push([req.method(),url.search,req.postData(),await req.headerValue('cookie'),await req.headerValue('referer')]);
                    if (url.pathname.endsWith('/programmes')) {
                        return route.fulfill({json:{programmes:[{title:'<img src=x> Safe text',duration:'6 weeks',url:invalid?'//evil.test':'/campaigns/sample'}]}});
                    }
                    if (url.pathname.endsWith('/consultation-fees')) {
                        if (empty) return route.fulfill({json:{fees:[]}});
                        if (slow) await new Promise(resolve=>setTimeout(resolve,300));
                        return route.fulfill({json:{fees:[{title:'Visit',duration:'30 min',currency:'INR',amount_minor:50000,display_price:'₹500'}]}});
                    }
                    if (url.pathname.endsWith('/practitioners')) {
                        return route.fulfill({json:{practitioners:[{name:'Example person',credentials:'A'.repeat(100),speciality:'Example'}]}});
                    }
                }
                const file = path.join(root,url.pathname);
                if (file.startsWith(root+'/assets/') && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({path:file});
                return route.fulfill({status:404,body:''});
            });
            await page.context().addCookies([{name:'test',value:'do-not-forward',url:'https://profile-fixture.test'}]);
            page.setDefaultTimeout(5000);
            await page.goto('https://profile-fixture.test/contact');
            const select = async loc => touch ? loc.tap() : loc.press('Enter');
            await select(page.locator('.support-fab'));
            const directory = page.locator('#support-directory');
            const records = directory.locator('#support-records');
            const topic = key => directory.locator('[data-directory="'+key+'"]');
            const message = page.locator('#support-message');
            await message.fill('Keep this draft');
            assert.equal(requests.length,0);
            if (width===744) assert.equal(await topic('programmes').count(),0);
            else {
                await select(topic('programmes'));
                await records.locator('li a').waitFor();
                assert.equal(await records.locator('li a').getAttribute('href'),'/campaigns/sample');
                assert.equal(await records.locator('img').count(),0);
                await select(topic('programmes'));
                assert.ok(await records.isHidden());
                invalid = true;
                await select(topic('programmes'));
                await records.getByText('Try again',{exact:true}).waitFor();
                assert.equal(await records.locator('li,a[href^="//"]').count(),0);
                invalid = false;
                await select(records.getByText('Try again',{exact:true}));
                await records.locator('li a').waitFor();
            }
            await select(topic('fees'));
            await records.getByText(/INR 500/).waitFor();
            if (process.env.SUPPORT_SCREENSHOTS) {
                await page.locator('#support-panel').screenshot({path:path.join(process.env.SUPPORT_SCREENSHOTS,'directory-'+width+'.png')});
            }
            empty = true;
            await select(topic('fees'));
            await select(topic('fees'));
            await records.getByText('No entries are published.').waitFor();
            empty = false;
            assert.equal(posts,0);
            assert.equal(await message.inputValue(),'Keep this draft');
            await select(page.locator('#support-form button[type=submit]').first());
            await page.locator('.support-event--error[role=alert]').waitFor();
            assert.equal(await page.locator('.support-turn #support-directory').count(),1);
            assert.equal(await message.inputValue(),'Keep this draft');
            slow = true;
            await select(topic('fees'));
            await select(topic('practitioners'));
            await records.getByText('Example person').waitFor();
            await page.waitForTimeout(350);
            assert.equal(await records.locator('li strong').innerText(),'Example person');
            assert.equal(await page.locator('#support-log').evaluate(e=>e.scrollWidth-e.clientWidth),0);
            assert.equal(await page.locator('#support-panel').evaluate(e=>e.scrollWidth-e.clientWidth),0);
            assert.equal(await message.inputValue(),'Keep this draft');
            assert.equal(posts,1);
            for (const read of requests) assert.deepEqual(read,['GET','',null,null,null]);
            assert.deepEqual(errors,[]);
            console.log('PASS published directory',width);
            await page.close();
        }
    } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
