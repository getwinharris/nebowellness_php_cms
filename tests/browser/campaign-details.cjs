// Intercept native campaign requests. No real credentials, external services or writes.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

const root = path.resolve(__dirname, '../..');
const origin = 'https://fixture.test';
const html = execFileSync('php', [path.join(root, 'tests/fixtures/campaign-details.php')], {
    encoding: 'utf8', env: {PATH: process.env.PATH, BAPX_TEST_MODE: '1', APP_URL: origin},
});

(async () => {
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        for (const width of [1440, 375, 390, 600, 601]) {
            const page = await browser.newPage({viewport: {width, height: 844}, hasTouch: width < 744,
                serviceWorkers: 'block', reducedMotion: 'reduce'});
            page.setDefaultTimeout(6000);
            const errors = [], saves = [], previews = [];
            const imageRequests = [];
            page.on('request', request => {
                if (request.url().includes('preview-sentinel')) imageRequests.push(request.url());
            });
            let mode = 'ok', release;
            const hold = new Promise(resolve => { release = resolve; });
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                if (url.pathname === '/admin/campaigns') return route.fulfill({contentType: 'text/html', body: html});
                if (url.pathname === '/admin/campaign_pages/save' && request.method() === 'POST') {
                    const data = await new Response(request.postDataBuffer(), {
                        headers: {'Content-Type': request.headers()['content-type']},
                    }).formData();
                    if (data.get('_preview_details') !== '1') {
                        saves.push(data);
                        return route.fulfill({status: 409, json: {error: 'Saved record changed.'}});
                    }
                    previews.push(data);
                    if (mode === 'conflict') return route.fulfill({status: 409, json: {error: 'Reload before previewing.'}});
                    if (mode === 'delay') await hold;
                    return route.fulfill({json: {html: '<p>Original <strong>body</strong></p><img src="/preview-sentinel" alt="Application image"><img src="https://remote.invalid/preview-sentinel" alt="Remote image"><details><summary>Preview question</summary><p>Preview answer</p></details>'}});
                }
                if (/^\/assets\/[A-Za-z0-9_/-]+\.(?:js|css|woff2)$/.test(url.pathname)) {
                    const file = path.join(root, url.pathname);
                    if (fs.existsSync(file)) return route.fulfill({path: file});
                }
                return route.fulfill({status: 404, body: ''});
            });

            await page.goto(origin + '/admin/campaigns');
            const form = page.locator('#resource-form');
            const edit = page.locator('.edit-item');
            const rows = page.locator('#campaign-detail-list > li');
            const preview = page.locator('#campaign-details-preview');
            const show = page.locator('#campaign-preview-details');
            const details = () => form.evaluate(f => new FormData(f).get('detail_sections'));
            const sections = async () => JSON.parse(await details());
            const dimensions = async () => {
                const sizes = await page.evaluate(() => ['html', '#campaign-details-editor', '#campaign-detail-list']
                    .map(s => { const el = document.querySelector(s); return el.scrollWidth - el.clientWidth; }));
                assert.ok(sizes.every(size => size <= 1), JSON.stringify(sizes));
            };
            await edit.first().click();
            assert.equal(await details(), null);
            assert.equal(await rows.count(), 1);
            assert.equal(await page.locator('#field-body').inputValue(), 'Original **body**');
            await page.locator('#field-media-files').setInputFiles({name: 'sample.png', mimeType: 'image/png', buffer: Buffer.from('fixture')});
            await page.locator('[data-detail-add=faq]').press('Enter');
            const faq = page.locator('#campaign-detail-list [data-type=faq]');
            const question = faq.locator('[data-detail-heading]');
            const answer = faq.locator('[data-detail-body]');
            assert.ok(await question.evaluate(el => el === document.activeElement));
            assert.ok(await form.evaluate(el => el.checkValidity()), 'draft accepts unfinished text');
            await page.locator('#field-status').selectOption('published');
            assert.ok(await question.evaluate(el => el.required && !el.checkValidity()));
            await question.fill('What should I bring?');
            await answer.fill('   ');
            assert.ok(await answer.evaluate(el => !el.checkValidity()));
            await faq.locator('[data-detail-visible]').uncheck();
            assert.ok(await form.evaluate(el => el.checkValidity()), 'hidden sections need not be finished');
            await faq.locator('[data-detail-visible]').check();
            await answer.fill('A notebook');
            await faq.locator('[data-detail-move="-1"]').press('Enter');
            const payload = await sections();
            assert.deepEqual(payload[0], {id:'', type:'faq', visible:true, content:{heading:'What should I bring?', body:'A notebook'}});
            assert.equal(payload[1].id, '1234567890abcdef');
            assert.ok(await question.evaluate(el => el === document.activeElement));
            await show.click();
            await preview.waitFor({state:'visible'});
            assert.deepEqual([...previews[0].keys()].sort(), ['_csrf', '_preview_details', 'body', 'detail_sections', 'id', 'revision', 'status']);
            assert.equal(previews[0].get('id'), 'sample');
            assert.ok(previews[0].get('revision'));
            assert.equal(previews[0].get('_csrf'), 'fixture-csrf');
            assert.equal(previews[0].get('status'), 'published');
            assert.equal(previews[0].get('body'), 'Original **body**');
            assert.deepEqual(JSON.parse(previews[0].get('detail_sections')), payload);
            assert.equal(await preview.locator('strong').innerText(), 'body');
            assert.equal(await preview.locator('img').count(),0);
            assert.match(await preview.innerText(), /Remote image/);
            await preview.locator('summary').press('Enter');
            assert.ok(await preview.getByText('Preview answer').isVisible());
            await dimensions();
            await answer.fill('Different answer');
            assert.ok(await preview.isHidden());
            mode = 'conflict';
            await show.click();
            await page.locator('#campaign-details-error').waitFor({state:'visible'});
            assert.match(await page.locator('#campaign-details-error').innerText(), /Reload/);
            assert.equal(await answer.inputValue(), 'Different answer');
            assert.equal(saves.length, 0);
            await page.locator('#save-btn').click();
            await page.locator('#campaign-save-error').waitFor({state:'visible'});
            assert.equal(saves.length, 1);
            assert.equal(saves[0].get('payment_fee'), '150.00');
            assert.equal(JSON.parse(saves[0].get('form_fields'))[0].key, 'goal');
            assert.deepEqual(JSON.parse(saves[0].get('detail_sections')), await sections());
            assert.equal(saves[0].get('media_files[]').name, 'sample.png');
            await rows.first().locator('[data-detail-remove]').click();
            await page.locator('[data-detail-undo]').press('Enter');
            assert.equal(await answer.inputValue(), 'Different answer');
            await rows.first().locator('[data-detail-remove]').click();
            await rows.first().locator('[data-detail-remove]').click();
            assert.equal(await details(), '[]');
            mode = 'delay';
            const request = page.waitForRequest(req => req.method() === 'POST');
            await show.click();
            await request;
            await edit.last().click();
            release();
            assert.equal(await details(), null);
            assert.equal(await page.locator('#field-body').inputValue(), 'Legacy text');
            assert.equal(await page.locator('#field-media-files').inputValue(), '');
            assert.equal(await rows.count(), 0);
            await page.locator('[data-detail-add=rich_text]').click();
            await rows.first().locator('[data-detail-body]').fill('A'.repeat(6000));
            await dimensions();
            await page.locator('[data-detail-add=rich_text]').evaluate(button => {
                for (let i = 0; i < 21; i++) button.click();
            });
            assert.equal(await rows.count(), 20);
            assert.ok(await page.locator('[data-detail-add=faq]').isDisabled());
            await form.locator('[type=reset]').click();
            assert.equal(await rows.count(), 0);
            assert.equal(await details(), null);
            assert.ok(await preview.isHidden());
            assert.deepEqual(errors, []);
            assert.deepEqual(imageRequests, []);
            console.log('Campaign section editing and preview passed at ' + width + 'px');
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
