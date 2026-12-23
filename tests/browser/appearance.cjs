// Synthetic snapshots only. Intercept all navigation, uploads and assets before network access.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const {root, alpha, state, render: renderFixture} = require('../fixtures/site-profile-data.cjs');

const origin = 'http://profile-fixture.test';
const url = origin + '/admin/appearance';
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAAEklEQVR4nGNgGAWjYBSMAggAAAQQAAFVN1rQAAAAAElFTkSuQmCC', 'base64');
// Supply installation-owned artwork even when the source has no bundled images.
const site = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'appearance-site-'));
process.on('exit', () => fs.rmSync(site,{recursive:true,force:true}));
for (const file of ['app/bootstrap.php','tests/fixtures/site-profile-view.php']) {
    fs.mkdirSync(path.dirname(path.join(site,file)), {recursive:true});
    fs.copyFileSync(path.join(root,file),path.join(site,file));
}
for (const dir of ['app/Services','app/Controllers','app/Router.php','app/routes.php','config','integrations','views']) {
    fs.symlinkSync(path.join(root,dir),path.join(site,dir));
}
fs.mkdirSync(path.join(site,'assets/images'), {recursive:true});
for (const name of fs.readdirSync(path.join(root,'assets')).filter(name => name.endsWith('.js'))) {
    fs.symlinkSync(path.join(root,'assets',name),path.join(site,'assets',name));
}
const settings = {id:'app_settings', logo_url:'/assets/images/fixture-logo.png',
    favicon_url:'/assets/images/fixture-icon.png', palette_primary:'#123456'};
for (const file of [settings.logo_url, settings.favicon_url]) fs.writeFileSync(path.join(site,file),png);
const render = (route, snapshot, unavailable) => renderFixture(route, snapshot, unavailable, site);
const pending = {...settings, site_profile:state(null, alpha)};
const published = {...settings, site_profile:state(alpha)};
const pages = {
    '/admin/appearance':render('/admin/appearance', pending),
    '/admin/appearance?published':render('/admin/appearance', published),
    '/admin/appearance?disabled':render('/admin/appearance', {...published,
        interaction:{enabled:'off',style:'minimal',colour:'#674098',cards:'on'}}),
    '/admin/appearance?offline':render('/admin/appearance', {}, true),
    '/contact?light':render('/contact', {...published,palette_primary:'#FFFFFF'}),
    '/contact':render('/contact', pending),
    '/contact?published':render('/contact', published)
};

async function check(browser, width, js) {
    const page = await browser.newPage({viewport:{width, height:844}, hasTouch:width<744,
        javaScriptEnabled:js, serviceWorkers:'block', reducedMotion:'reduce'});
    page.setDefaultTimeout(5000);
    const errors = [], posts = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const req = route.request(), u = new URL(req.url());
        if (u.origin !== origin) return route.abort();
        if (req.method() !== 'GET') {
            posts.push(req);
            return route.fulfill({status:204});
        }
        const html = pages[u.pathname + u.search];
        if (html) return route.fulfill({contentType:'text/html', body:html});
        if ([settings.logo_url, settings.favicon_url].includes(u.pathname))
            return route.fulfill({contentType:'image/png', body:png});
        const file = path.join(root, u.pathname);
        if (file.startsWith(root + '/assets/') && fs.existsSync(file) && fs.statSync(file).isFile())
            return route.fulfill({path:file});
        return route.fulfill({status:404, body:''});
    });

    const fits = async () => assert.ok(await page.evaluate(() =>
        document.documentElement.scrollWidth <= innerWidth + 1), 'Page overflow at ' + width);
    const post = async button => {
        const before = posts.length;
        const response = page.waitForResponse(r => r.request().method() === 'POST');
        await button.press('Enter');
        await response;
        assert.equal(posts.length, before + 1);
        const req = posts.at(-1);
        assert.equal(req.url(), url + '/save');
        const data = await new Response(req.postDataBuffer(), {
            headers:{'Content-Type':req.headers()['content-type']}
        }).formData();
        assert.equal(data.get('_csrf'), 'fixture-token');
        assert.match(data.get('appearance_revision'), /^[a-f0-9]{64}$/);
        return data;
    };
    await page.goto(url);
    await fits();
    const notice = page.locator('.appearance-status');
    assert.ok(await notice.locator('a[href="/admin/site-profile"]').isVisible());
    assert.match(await notice.innerText(), /publish/i);
    const form = page.locator('form:has([name=palette_primary])');
    const controls = form.locator('input[type=color], input[type=file]');
    assert.equal(await controls.count(), 8);
    assert.deepEqual(await controls.evaluateAll(inputs => inputs.filter(el =>
        ![...el.labels].some(l => l.textContent.trim())).map(el => el.name)), [], 'Missing control labels');

    for (const [name, value] of Object.entries({primary:'#8a125a',secondary:'#a75d03',canvas:'#ffeada',text:'#132b52',link:'#85343c'})) {
        const id = 'palette_' + name;
        await form.locator('#' + id).fill(value);
        if (js) assert.equal((await form.locator('output[for="' + id + '"]').innerText()).trim().toLowerCase(), value);
    }
    const preview = form.locator('[data-pointer-preview]');
    assert.equal(await page.locator('body').getAttribute('data-pointer-ink'), '#123456');
    assert.equal(await page.locator('body').getAttribute('data-pointer-style'), 'orbit');
    assert.ok(await form.locator('#pointer-enabled').isChecked());
    assert.ok(await form.locator('#card-feedback').isChecked());
    if (js) {
        assert.equal(await preview.getAttribute('data-pointer-ink'), '#8a125a');
        assert.equal(await preview.getAttribute('data-pointer-accent'), '#a75d03');
        await form.locator('#pointer-colour').fill('#642d78');
        assert.equal(await form.locator('#pointer-source').inputValue(), 'custom');
        assert.equal(await preview.getAttribute('data-pointer-ink'), '#642d78');
        assert.equal(await page.locator('body').getAttribute('data-pointer-ink'), '#123456');
        assert.match(await preview.innerText(), /pause animation/);
        if (width===1440) await page.emulateMedia({reducedMotion:'no-preference'});
        for (const style of ['halo', 'minimal', 'orbit']) {
            await form.locator('.motion-styles [value='+style+']').check();
            assert.equal(await preview.getAttribute('data-pointer-style'),style);
            if (width===1440) {
                await preview.hover();
                const pointer = page.locator('.site-pointer[data-style='+style+']');
                await pointer.waitFor({state:'attached'});
                assert.equal(await pointer.evaluate(el=>getComputedStyle(el).color),'rgb(100, 45, 120)');
            }
        }
        await form.locator('#pointer-enabled').uncheck();
        assert.equal(await preview.getAttribute('data-pointer-style'),'off');
        if (width===1440) {
            await preview.hover();
            await page.locator('.site-pointer').waitFor({state:'detached'});
            await page.emulateMedia({reducedMotion:'reduce'});
        }
        const sample = page.locator('#appearance-preview');
        await form.locator('#palette_primary').fill('#ffffff');
        assert.equal(await sample.locator('.appearance-sample').evaluate(el=>getComputedStyle(el).color),'rgb(0, 0, 0)');
        await form.locator('#palette_primary').fill('#8a125a');
        assert.equal(await sample.locator('.appearance-sample').evaluate(el=>getComputedStyle(el).color),'rgb(255, 255, 255)');
        assert.equal(await sample.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 234, 218)');
        assert.equal(await sample.evaluate(el => getComputedStyle(el).color), 'rgb(19, 43, 82)');
        const feedback = form.locator('.appearance-contrast');
        await form.locator('#palette_text').fill('#ffeada');
        assert.match(await feedback.innerText(), /increase contrast/i);
        await form.locator('#palette_text').fill('#132b52');
        assert.doesNotMatch(await feedback.innerText(), /increase contrast/i);
    }
    for (const kind of ['logo','favicon']) {
        const field = form.locator('#' + kind + '-file');
        await field.setInputFiles({name:'sample.png', mimeType:'image/png', buffer:png});
        if (js) {
            const image = form.locator('[data-appearance-image="' + kind + '"]');
            await image.waitFor({state:'visible'});
            await image.evaluate(img => img.decode());
            assert.ok(await image.evaluate(img => img.src.startsWith('blob:') && img.naturalWidth === 16));
        }
    }
    if (!js) await form.locator('#favicon-file').setInputFiles([]);
    const remove = form.locator('[name=favicon_remove]');
    if (width < 744) await remove.tap();
    else await remove.press('Space');
    assert.ok(await remove.isChecked());
    if (js) {
        assert.equal(await form.locator('#favicon-file').evaluate(el => el.files.length), 0);
        assert.ok(await form.locator('[data-appearance-image=logo]').isVisible());
        assert.ok(await form.locator('[data-appearance-image=favicon]').isHidden());
    }
    await fits();
    assert.equal(posts.length, 0, 'A preview must never submit');
    const reset = await post(page.locator('button[name=reset_palette]'));
    assert.equal(reset.get('reset_palette'), '1');
    assert.ok(![...reset.keys()].some(k => /^(logo_|favicon_|palette_|interaction|pointer_)/.test(k)), 'Reset included artwork or edited fields');

    await page.goto(url + '?published');
    await fits();
    await form.locator('#palette_primary').fill('#8a125a');
    await form.locator('#pointer-source').selectOption('custom');
    await form.locator('#pointer-colour').fill('#674098');
    await form.locator('.motion-styles [value=halo]').check();
    await form.locator('#card-feedback').uncheck();
    await form.locator('#pointer-enabled').uncheck();
    await form.locator('[name=logo_remove]').press('Space');
    const saved = await post(form.getByRole('button', {name:/save appearance/i}));
    assert.equal(saved.get('logo_remove'), '1');
    assert.equal(saved.get('palette_primary'), '#8a125a');
    assert.equal(saved.get('interaction[colour]'), '#674098');
    assert.equal(saved.get('interaction[style]'), 'halo');
    assert.equal(saved.get('interaction[cards]'), 'off');
    assert.equal(saved.get('interaction[enabled]'), 'off');
    assert.equal(saved.get('pointer_source'), 'custom');
    assert.ok(!saved.has('reset_palette') && !saved.has('favicon_remove'));

    await page.goto(url + '?offline');
    assert.ok(await page.locator('main [role=alert]').first().isVisible());
    assert.equal(await page.locator('form[action="/admin/appearance/save"] button:enabled').count(), 0);
    if (width===1440 && js) {
        await page.goto(url + '?disabled');
        await page.emulateMedia({reducedMotion:'no-preference'});
        await form.locator('#motion-title').hover();
        assert.equal(await page.locator('.site-pointer').count(),0);
        await form.locator('#pointer-enabled').check();
        await preview.hover();
        await page.locator('.site-pointer[data-style=minimal]').waitFor({state:'attached'});
        await form.locator('#motion-title').hover();
        await page.locator('.site-pointer').waitFor({state:'detached'});
        assert.equal(await page.locator('body').getAttribute('data-pointer-style'),'off');
    }
    await page.goto(origin + '/contact?light');
    const button = page.locator('.contact-form__submit');
    assert.deepEqual(await button.evaluate(el=>[getComputedStyle(el).color,getComputedStyle(el).backgroundColor]),['rgb(0, 0, 0)','rgb(255, 255, 255)']);
    await page.goto(origin + '/contact');
    assert.equal(await page.locator('.brand img, link[rel=icon]').count(), 0);
    await page.goto(origin + '/contact?published');
    assert.equal(await page.locator('.brand img').getAttribute('src'), settings.logo_url);
    assert.equal(await page.locator('link[rel=icon]').getAttribute('href'), settings.favicon_url);
    assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim()), '#123456');
    assert.equal(posts.length, 2);
    assert.deepEqual(errors, []);
    console.log('PASS Appearance', width, js ? 'preview' : 'native forms');
    await page.close();
}

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const width of [375,390,960,961,1440]) await check(browser, width, true);
        await check(browser, 375, false);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
