// Synthetic PHP views and intercepted native navigations only. No application writes.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync} = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../..');
const origin = 'https://fixture.test';
const cases = [
    ...['save_draft', 'publish', 'discard', 'restore'].map(action => ['site-profile', 'profile_action', action]),
    ['appearance', 'reset_palette', '1'],
    ['cms-pages', 'page_action', 'duplicate:example'],
    ['cms-pages', 'page_action', 'add:hero'],
    ['cms-pages', 'page_action', 'publish'],
    ['_cashfree', 'cashfree_action', 'save'],
];
const views = new Map();
for (const [view] of cases) {
    if (!views.has(view)) views.set(view, execFileSync('php', [path.join(root, 'tests/fixtures/admin-submit.php'), view], {
        encoding: 'utf8', env: {PATH: process.env.PATH, BAPX_TEST_MODE: '1', APP_URL: origin},
    }));
}

(async () => {
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        for (const width of [375, 1440]) {
            const page = await browser.newPage({viewport: {width, height: 844}, serviceWorkers: 'block'});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                if (request.method() === 'POST') return route.fulfill({status: 204});
                const html = views.get(url.pathname.slice(1));
                if (html) return route.fulfill({contentType: 'text/html', body: html});
                if (/^\/assets\/[a-z0-9\/-]+\.(js|css)$/i.test(url.pathname)) {
                    const file = path.join(root, url.pathname);
                    if (existsSync(file)) return route.fulfill({path: file});
                }
                return route.fulfill({status: 404, body: ''});
            });

            for (const [view, key, action] of cases) {
                await page.goto(origin + '/' + view);
                const button = page.locator(view === '_cashfree' ? '#cashfree form.admin-form button[type=submit]' :
                    `button[name="${key}"][value="${action}"]`);
                const form = button.locator('xpath=ancestor::form');
                const original = await button.textContent();
                const confirm = form.locator('[name=confirm]');
                if (await confirm.count()) {
                    await button.click();
                    assert.equal(await form.getAttribute('aria-busy'), null, 'native validation must not lock the form');
                    await confirm.check();
                }
                const posted = page.waitForResponse(response => response.request().method() === 'POST');
                if (action === 'save_draft') await page.locator('#profile-name').press('Enter');
                else await button.click();
                const request = (await posted).request();
                const data = await new Response(request.postDataBuffer(), {
                    headers: {'Content-Type': request.headers()['content-type']},
                }).formData();
                assert.deepEqual(data.getAll(key), [action], `${view} must submit exactly the selected action`);
                assert.equal(data.get('_csrf'), 'fixture-csrf');
                if (view === 'site-profile') assert.equal(data.get('profile_revision'), 'fixture-revision');
                assert.equal(await button.textContent(), 'Saving…');
                assert.equal(await form.locator('[aria-disabled=true]').count(), 1);
                const blocked = await form.evaluate(element => {
                    let prevented;
                    window.addEventListener('submit', event => { prevented = event.defaultPrevented; }, {once: true});
                    element.requestSubmit(element.querySelector('button:not([disabled])'));
                    return prevented;
                });
                assert.equal(blocked, true, 'a second action on the same form must be blocked');
                if (action === 'save_draft') {
                    await page.goto(origin + '/appearance');
                    await page.goBack();
                    assert.equal(await button.textContent(), original);
                    assert.equal(await form.getAttribute('aria-busy'), null);
                    continue;
                }
                // Explicitly model a persisted return even when the browser runner disables its back-forward cache.
                await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
                assert.equal(await button.textContent(), original);
                assert.equal(await form.getAttribute('aria-busy'), null);
                assert.equal(await button.getAttribute('aria-disabled'), null);
            }
            await page.goto(origin + '/site-profile');
            const save = page.locator('[value=save_draft]');
            await save.evaluate(button => button.form.addEventListener('submit', event => event.preventDefault(), {once: true}));
            await save.click();
            assert.equal(await save.textContent(), 'Save draft', 'cancelled submission should stay editable');
            assert.deepEqual(errors, []);
            console.log(`admin-submit: ${cases.length} native actions passed at ${width}px`);
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
