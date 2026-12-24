// NODE_PATH=<directory containing playwright> node tests/browser/public-reading.cjs
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const origin = 'https://reading.test';
const independent = fs.existsSync(path.join(root,'config/independent-site'));
const longPages = ['/terms', '/privacy', '/blog/example', '/ai-assistants'];
const forms = ['/contact', '/campaigns/first-coaching', '/pages/fixture'];
const recovery = ['/blog/missing', '/blog/disabled', '/pages/unavailable'];
const pages = ['/', '/about', '/campaigns', '/support', '/blog', '/blog/category/wellness', '/missing', ...longPages, ...forms, ...recovery];
const html = new Map([...pages, '/contact?fee=intro', '/contact?fee=unknown'].map(url => {
    const embedded = forms.includes(url) && url !== '/contact';
    const fixture = embedded ? 'cms-page-view' : 'public-reading';
    // The reference host selects bundled content inside PHP. Chrome never visits it.
    const env = {PATH:process.env.PATH, BAPX_TEST_MODE:'1', APP_URL:embedded ? origin : 'https://nebowellness.com',
        BAPX_MYSQL_HOST:'127.0.0.1', BAPX_MYSQL_PORT:'1', BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb'};
    return [url, execFileSync('php', ['tests/fixtures/' + fixture + '.php', url, 'forms'], {cwd:root, env, encoding:'utf8'})];
}));

// Normalize CSS color-mix() and rgb() with Chrome before comparing opaque text and paper.
function lowContrast(controls) {
    const ctx = document.createElement('canvas').getContext('2d');
    function luminance(color) {
        ctx.fillStyle = color;
        ctx.fillRect(0, 0, 1, 1);
        const [r, g, b] = Array.from(ctx.getImageData(0, 0, 1, 1).data, v => v / 255)
            .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
        return .2126 * r + .7152 * g + .0722 * b;
    }
    return controls.filter(el => {
        if (!el.getClientRects().length) return false;
        let surface = el;
        while (surface && getComputedStyle(surface).backgroundColor === 'rgba(0, 0, 0, 0)') surface = surface.parentElement;
        const a = luminance(getComputedStyle(el).color);
        const b = luminance(surface ? getComputedStyle(surface).backgroundColor : '#fff');
        return (Math.max(a, b) + .05) / (Math.min(a, b) + .05) < 4.5;
    }).map(el => el.className || el.tagName);
}

async function verifyFooter(page, url, context) {
    const footer = page.locator('.site-footer');
    const social = footer.locator('.footer-social a');
    const expected = {
        Instagram: 'https://www.instagram.com/fixture_studio/',
        Facebook: 'https://www.facebook.com/fixture.studio',
        YouTube: 'https://www.youtube.com/@fixture-studio',
    };
    const channels = url === '/support' ? Object.keys(expected) : url === '/blog/missing' ? ['YouTube'] : [];
    assert.equal(await social.count(), channels.length, context);
    for (const name of channels) {
        const link = social.and(page.getByRole('link', {name, exact:true}));
        assert.equal(await link.getAttribute('aria-label'), name, context);
        assert.equal(await link.getAttribute('href'), expected[name], context);
        assert.ok(await link.evaluate(a => a.target === '_blank' && a.relList.contains('noopener') &&
            a.relList.contains('noreferrer') && a.getBoundingClientRect().width >= 44 &&
            a.getBoundingClientRect().height >= 44 && a.tabIndex === 0), context);
        assert.ok(await link.locator('svg[aria-hidden=true]').isVisible(), context);
    }
    assert.deepEqual(await footer.locator('.footer-legal a:visible').evaluateAll(links => links.map(a => a.pathname).sort()),
        ['/ai-assistants', '/privacy', '/terms'], context);
    assert.ok(await footer.locator('a[href="/contact#contact-form"]').first().isVisible(), context);
    const top = footer.locator('.footer-top-link[href="#top"]').and(page.getByRole('link', {name:'Back to top', exact:true}));
    assert.ok(await top.isVisible(), context);
    if (url !== '/support') return;
    await social.first().focus();
    await page.keyboard.press('Tab');
    assert.ok(await social.nth(1).evaluate(a => a === document.activeElement &&
        getComputedStyle(a).outlineStyle !== 'none'), context);
    await top.press('Enter');
    await page.waitForFunction(() => location.hash === '#top' && scrollY < 2);
}

async function verifyProgramRail(page, width) {
    const rail = page.locator('#program-rail');
    const cards = rail.locator('.program-slide__card-link');
    const first = cards.first();
    assert.equal(await first.getAttribute('href'), '/campaigns/first-coaching');
    await first.scrollIntoViewIfNeeded();
    await first.locator('img').evaluate(image => image.decode());
    for (const motion of ['reduce', 'no-preference']) {
        await page.emulateMedia({reducedMotion:motion});
        const context = 'Program rail at ' + width + ', motion ' + motion;
        if (width >= 744) {
            await first.hover();
            assert.ok(await first.evaluate(a => a.matches(':hover[data-card-hover]') &&
                getComputedStyle(a).outlineStyle === 'none'), context + ' pointer outline');
            if (motion === 'no-preference') {
                await page.waitForFunction(() => getComputedStyle(document.querySelector(
                    '#program-rail .program-slide__cover')).opacity === '0');
            }
        }
        assert.ok(await cards.evaluateAll(links => links.every(a => {
            const box = a.getBoundingClientRect();
            const body = a.querySelector('.program-slide__body');
            const style = getComputedStyle(body);
            const media = a.querySelector('.program-slide__media').getBoundingClientRect();
            return parseFloat(style.paddingInlineStart) >= 14 && parseFloat(style.paddingInlineEnd) >= 14 &&
                Math.abs(media.width - box.width) < 1 && body.scrollWidth <= body.clientWidth + 1 &&
                [...body.querySelectorAll('h3, p, .program-slide__link, .action-arrow')].every(el => {
                    const r = el.getBoundingClientRect();
                    return r.width > 0 && r.left > box.left && r.right < box.right && r.bottom <= box.bottom + 1;
                });
        })), context + ' caption and arrow fit');
    }
    await page.emulateMedia({reducedMotion:'reduce'});
    await rail.press('Tab');
    assert.ok(await first.evaluate(a => a.matches(':focus-visible') && getComputedStyle(a).outlineStyle !== 'none' &&
        parseFloat(getComputedStyle(a).outlineWidth) >= 2), 'Programme keyboard focus at ' + width);
    if (width < 744) {
        await first.tap();
        await page.waitForURL(origin + '/campaigns/first-coaching');
    }
}

async function run(browser, width, js) {
    const page = await browser.newPage({viewport:{width, height:width === 375 ? 812 : 844},
        hasTouch:width < 744, javaScriptEnabled:js, reducedMotion:'reduce', serviceWorkers:'block'});
    page.setDefaultTimeout(4000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', r => {
        const req = r.request(), url = new URL(req.url());
        if (req.method() !== 'GET') errors.push(req.method() + ' ' + url.pathname);
        if (req.method() !== 'GET' || url.origin !== origin) return r.abort();
        const route = url.pathname + url.search;
        if (html.has(route)) return r.fulfill({contentType:'text/html', body:html.get(route)});
        const file = path.join(root, url.pathname);
        return file.startsWith(root + '/assets/') && fs.existsSync(file) && fs.statSync(file).isFile()
            ? r.fulfill({path:file}) : r.abort();
    });
    try {
        for (const url of js ? pages : [...forms, '/support', '/privacy', '/campaigns', ...recovery]) {
            await page.goto(origin + url);
            const context = url + ' at ' + width;
            assert.equal(await page.locator('main h1:visible').count(), 1, context);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), 0, context);
            if (width < 744) assert.ok(await page.locator('.footer-links a, .footer-legal a').evaluateAll(
                links => links.length > 0 && links.every(a => a.getBoundingClientRect().height >= 44)), context);
            if (['/support', '/blog/missing', '/pages/fixture'].includes(url)) await verifyFooter(page, url, context);
            const text = page.locator('main .eyebrow.serif-accent, .team-slide__role, .page-cta-card__eyebrow, ' +
                '.consultation-invitation__contact a, .not-found-actions a, .cms-markdown a, .blog-article__breadcrumbs a, ' +
                '.support-privacy-link, .campaign-index__intro a, .consultation-fees .btn-outline');
            assert.deepEqual(await text.evaluateAll(lowContrast), [], context);
            if (independent && ['/privacy','/terms'].includes(url)) {
                const count = await page.locator('.document-page h2').count();
                assert.equal(await page.locator('.reading-outline').count(), js && count >= 3 ? 1 : 0, context);
                assert.ok(await page.locator('.document-page__content').innerText(), context);
            } else if (longPages.includes(url)) {
                const outline = page.locator('.reading-outline');
                assert.equal(await outline.count(), js ? 1 : 0, context);
                if (js) {
                    if (['/terms','/privacy'].includes(url)) assert.equal(await page.locator('.document-page__header + .reading-outline').count(), 1);
                    const summary = outline.locator('summary');
                    if (width < 744) await summary.tap(); else await summary.press('Enter');
                    assert.ok(await outline.locator('a').evaluateAll(links => links.length >= 3 && links.every(a => {
                        const target = document.getElementById(a.hash.slice(1));
                        return target && target.textContent.trim() === a.textContent && !target.closest('[hidden], details');
                    })), context);
                    await outline.locator('a').nth(1).press('Enter');
                    await page.waitForFunction(() => document.activeElement === document.querySelector(':target'));
                    assert.ok(await page.evaluate(() => document.activeElement.getBoundingClientRect().top >=
                        document.querySelector('.site-header').getBoundingClientRect().bottom - 1), context);
                }
            }
            if (forms.includes(url)) {
                const codes = page.locator('.email-otp input');
                assert.equal(await codes.count(), url === '/pages/fixture' ? 2 : 1, context);
                assert.ok(await codes.evaluateAll(inputs => inputs.every(input => {
                    const status = document.getElementById(input.getAttribute('aria-describedby'));
                    return input.autocomplete === 'one-time-code' && input.required &&
                        status === input.closest('.email-otp').querySelector('[role=status]');
                })), context);
                assert.equal(await page.locator('.otp-send:visible').count(), js ? await codes.count() : 0, context);
                assert.equal(await page.locator('.verification-note:visible').count(), js ? 0 : await codes.count(), context);
                if (!js && url === '/contact') {
                    await page.locator('.verification-note a').press('Enter');
                    assert.ok(page.url().endsWith('#contact-details-title'));
                }
            }
            if (url === '/blog/example') assert.equal(await page.locator('.blog-article__breadcrumbs a').last().innerText(), independent ? 'Journal' : 'Wellness Insights');
            if (independent && (url === '/' || url === '/about')) {
                const intro = page.locator('main .site-introduction');
                assert.equal(await intro.locator('h1').innerText(), 'Service website');
                assert.equal(await intro.locator('.btn-primary').getAttribute('href'), '/contact#contact-form');
                assert.equal(await intro.locator('.btn-outline').getAttribute('href'), '/campaigns');
                assert.doesNotMatch(await page.locator('main').innerText(), /Nebo|Kanyakumari/i);
            } else if (url === '/' || url === '/about') {
                const actions = page.locator('main .nebo-home-hero .btn-primary, main .nebo-about-page .btn-primary');
                assert.equal(await actions.count(), url === '/' ? 1 : 2);
                assert.ok(await actions.evaluateAll(nodes => nodes.every(a => a.textContent.trim() === 'Request a consultation' &&
                    a.getAttribute('href') === '/contact#contact-form')));
                if (url === '/') {
                    const feature = page.locator('main .therapy-feature');
                    assert.equal(await feature.locator('h3 a').getAttribute('href'), '/campaigns/first-coaching');
                    assert.equal(await feature.locator('.therapy-product__link').getAttribute('href'), '/campaigns/first-coaching#campaign-enquiry');
                    await verifyProgramRail(page, width);
                }
            }
            if (url === '/campaigns/first-coaching') {
                assert.match(await page.locator('#faq').innerText(), /Individual coaching/);
                assert.equal(await page.locator('#faq a').last().getAttribute('href'),'/campaigns#faq');
                if (js) {
                    const choice=page.locator('#audience-choice');
                    assert.ok(await choice.isVisible());
                    await choice.locator('[data-decline]').press('Enter');
                    assert.ok(await choice.isHidden());
                    assert.equal(await page.locator('iframe[src*="measurement"]').count(),0);
                }
                await page.locator('.campaign-hero__actions a').first().press('Enter');
                assert.ok(page.url().endsWith('#campaign-enquiry'));
                const service = page.locator('.campaign-enquiry__service');
                assert.match(await service.innerText(), /Individual coaching/);
                await service.press('Enter');
                assert.ok(page.url().endsWith('#campaign-introduction'));
            }
            if (url === '/campaigns') {
                assert.ok(await page.locator('#faq h2').isVisible());
                assert.equal(await page.locator('.campaign-index__actions > a').getAttribute('href'), '/contact#contact-form');
                const directory = page.locator('.service-directory');
                await directory.locator('summary').press('Enter');
                assert.deepEqual(await directory.locator('nav a:visible').evaluateAll(links => links.map(link => link.pathname)),
                    ['/campaigns/first-coaching', '/campaigns/mentoring']);
                await directory.locator('summary').press('Enter');
                const cards = page.locator('.campaign-index .therapy-grid a');
                assert.equal(await cards.count(), 2);
                assert.match(await cards.first().locator('.therapy-facts').innerText(), /6 weeks · INR 1,234.05/);
                assert.equal(await cards.last().locator('.therapy-facts').count(), 0);
                assert.equal(await cards.locator('img').count(), independent ? 0 : 2);
                assert.ok(await cards.evaluateAll(nodes => nodes.every(a => a.querySelector('h2') &&
                    a.querySelector('.therapy-product__link') && !a.querySelector('a, button'))));
                if (width < 744) await cards.first().locator(independent ? 'h2' : 'img').tap();
                else {
                    await cards.first().focus();
                    await page.keyboard.press('Tab');
                    assert.ok(await cards.last().evaluate(a => a === document.activeElement && getComputedStyle(a).outlineStyle !== 'none'));
                    await page.keyboard.press('Shift+Tab');
                    await page.keyboard.press('Enter');
                }
                await page.waitForURL(origin + '/campaigns/first-coaching');
            }
            if (url === '/contact') {
                await page.locator('.contact-fees-link').press('Enter');
                assert.ok(page.url().endsWith('#consultation-fees'));
                await page.locator('.consultation-fee .btn').press('Enter');
                await page.waitForURL(origin + '/contact?fee=intro#contact-form');
                const selection = page.locator('#contact-form .consultation-selection');
                assert.match(await selection.innerText(), /First consultation.*30 minutes.*USD 125/);
                assert.match(await page.locator('#contact-message').inputValue(), /First consultation/);
                await selection.locator('a').press('Enter');
                assert.ok(page.url().endsWith('#consultation-fees'));
                await page.goto(origin + '/contact?fee=unknown');
                assert.equal(await page.locator('.consultation-selection').count(), 0);
                assert.equal(await page.locator('#contact-message').inputValue(), '');
            }
            if (url.startsWith('/blog/') && recovery.includes(url)) {
                assert.equal(await page.locator('.not-found-actions a[href="/blog"]').count(), url === '/blog/missing' ? 1 : 0);
            }
            if (url === '/pages/unavailable') assert.equal(await page.locator('main a').getAttribute('href'), '/contact#contact-form');
            if (url === '/support') assert.equal(await page.locator('.support-privacy-link').getAttribute('href'), '/privacy#support-privacy');
            if (['/blog','/blog/category/wellness'].includes(url)) assert.match(await page.locator('.blog-editorial__header p').innerText(), /^1 article from /);
        }
        assert.deepEqual(errors, []);
    } finally { await page.close(); }
}
(async () => {
    const browser = await chromium.launch({channel:'chrome', headless:true});
    try {
        for (const width of [1440, 375, 390, 743, 744]) await run(browser, width, true);
        await run(browser, 375, false);
        console.log('Public reading, wayfinding and verification passed');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
