// Isolated browser coverage for the homepage profile selector. No clinic records or image files.
'use strict';
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const {chromium} = require('playwright');

const root = path.resolve(__dirname, '../..');
const origin = 'https://reading.test';
const fullTeam = ['Amina Vale', 'Bill Lake', 'Casey Moss', 'Dev Snow', 'Emi North', 'Fran Stone'].map((name, i) => ({
    name: 'Dr ' + name, speciality: 'Practice ' + (i + 1), credentials: 'Credential ' + i,
    registration_number: i === 5 ? 'EXAMPLE-123' : '',
    description: i === 3 ? 'An intentionally longer biography for the fourth practitioner. '.repeat(3) : 'Biography ' + i,
    photo_url: i === 2 ? '/assets/default-male.webp' : i === 4 ? '' : '/fixture-' + i + '.svg',
}));

// The first row simulates a surviving inventory URL whose image was lost on deployment.
const smallTeam = [{...fullTeam[0], photo_url:'/assets/images/media/uploads/2026/12/missing-abcdef12.webp'}, fullTeam[1]];
const render = profiles => execFileSync('php', ['-r', `
    ob_start();
    require 'tests/fixtures/public-reading.php';
    ob_end_clean();
    $consultants = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    require app_path('views/layouts/app.php');
`, '/'], {
    input: JSON.stringify(profiles), cwd: root, encoding: 'utf8',
    env: {PATH: process.env.PATH, BAPX_TEST_MODE: '1', APP_URL: origin,
        BAPX_MYSQL_HOST: '127.0.0.1', BAPX_MYSQL_PORT: '1', BAPX_REMOTE_DB_URL: 'http://127.0.0.1:1/remotedb'},
});

const teams = [fullTeam, smallTeam.slice(0,1), smallTeam].map(profiles => ({profiles, html:render(profiles)}));

async function verify(browser, width, js, {profiles, html} = teams[0]) {
    const small = profiles.length <= 2;
    const mobile = width < 744;
    const page = await browser.newPage({viewport:{width,height:844}, javaScriptEnabled:js, hasTouch:mobile,
        serviceWorkers:'block', reducedMotion:'reduce'});
    const errors = [];
    page.setDefaultTimeout(5000);
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const req = route.request(), url = new URL(req.url());
        if (url.origin !== origin || req.method() !== 'GET') return route.abort();
        if (url.pathname === '/') return route.fulfill({contentType:'text/html', body:html});
        if (/^\/fixture-\d\.svg$/.test(url.pathname)) return route.fulfill({contentType:'image/svg+xml',
            body:'<svg xmlns="http://www.w3.org/2000/svg" width="400" height="500"><rect width="400" height="500" fill="teal"/></svg>'});
        if (['/assets/team-showcase.js', '/assets/css/band.css'].includes(url.pathname)) {
            return route.fulfill({path:path.join(root,url.pathname)});
        }
        return route.abort();
    });
    try {
        await page.goto(origin + '/#team');
        const rail = page.locator('#team-rail');
        const portraits = rail.locator('.team-slide__media');
        const dots = page.locator('[data-team-index]');
        const controls = page.locator('[data-team-controls]');
        const click = el => mobile ? el.tap() : el.click();
        assert.equal(await portraits.count(), profiles.length);
        assert.deepEqual(await portraits.locator('.team-slide__initials').allTextContents(), small ? ['AV'] : ['CM','EN']);
        assert.equal(await controls.isVisible(), js && profiles.length > 1);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        for (const [i,profile] of profiles.entries()) {
            const portrait = portraits.nth(i);
            assert.equal(await portrait.getAttribute('aria-label'), 'View ' + profile.name);
            const image = portrait.locator('img');
            if (small ? i === 0 : [2,4].includes(i)) assert.equal(await image.count(), 0);
            else assert.equal(await image.getAttribute('src'), profile.photo_url);
        }
        async function verifyBio(bio, profile) {
            assert.ok(await bio.isVisible());
            assert.equal(await bio.locator('h3').innerText(), profile.name);
            assert.equal(await bio.locator('.team-slide__role').textContent(), profile.speciality);
            assert.ok((await bio.textContent()).includes(profile.credentials));
            assert.ok((await bio.textContent()).includes(profile.description.trim()));
            assert.equal((await bio.textContent()).includes('EXAMPLE-123'), Boolean(profile.registration_number));
            assert.ok(await bio.locator('a').isVisible());
            const contact = new URL(await bio.locator('a').getAttribute('href'), origin);
            assert.equal(contact.origin + contact.pathname + contact.hash, origin + '/contact#contact-form');
            assert.equal(contact.searchParams.get('consultant'), profile.name);
        }
        async function verifySequence(i) {
            const visible = await rail.evaluate(el => {
                const r = el.getBoundingClientRect();
                return [...el.querySelectorAll('.team-slide__media')].flatMap((btn, index) => {
                    const b = btn.getBoundingClientRect();
                    return b.width && b.x >= r.x-1 && b.right <= r.right+1
                        ? [{index, x:b.x, width:b.width, bottom:b.bottom}] : [];
                }).sort((a,b) => a.x-b.x);
            });
            const phone = page.viewportSize().width < 744;
            const count = Math.min(profiles.length, phone ? 2 : 3);
            const expected = Array.from({length:count}, (_, offset) => (i + offset) % profiles.length);
            if (!phone) expected.reverse();
            assert.deepEqual(visible.map(item => item.index), expected, 'Show consecutive practitioners beside profile ' + i);
            const featured = visible.find(item => item.index === i);
            const previews = visible.filter(item => item.index !== i);
            assert.ok(previews.every(item => item.width < featured.width), 'The selected portrait should be largest');
            if (!phone) assert.ok(previews.every(item => Math.abs(item.bottom - featured.bottom) < 2));
        }
        if (js && small) {
            await verifySequence(0);
            assert.equal(await rail.locator('.team-slide__media:visible').count(), profiles.length);
            const current = page.locator('#team-detail .team-slide__body:visible');
            await verifyBio(current, profiles[0]);
            assert.ok(await portraits.first().locator('.team-slide__initials').isVisible());
            if (profiles.length === 2) {
                for (const direction of ['prev', 'next']) {
                    for (const index of [1, 0]) {
                        await click(page.locator(`[data-rail-${direction}=team-rail]`));
                        await verifyBio(current, profiles[index]);
                        await verifySequence(index);
                        assert.equal(await portraits.nth(index).getAttribute('aria-pressed'), 'true');
                        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                    }
                }
                await portraits.last().locator('img').evaluate(img => img.decode());
            }
        } else if (js) {
            async function selected(i) {
                await page.locator(`[data-team-index="${i}"][aria-pressed="true"]`).waitFor();
                assert.equal(await portraits.and(page.locator('[aria-pressed=true]')).count(), 1);
                assert.equal(await portraits.nth(i).getAttribute('aria-pressed'), 'true');
                assert.equal(await dots.nth(i).getAttribute('aria-pressed'), 'true');
                await verifySequence(i);
                await verifyBio(page.locator('#team-detail .team-slide__body:visible'), profiles[i]);
                assert.ok(await portraits.evaluateAll(buttons => buttons.every(button => {
                    const image = button.querySelector('img');
                    return !image || getComputedStyle(image).filter === (button.ariaPressed === 'true' ? 'none' : 'grayscale(1)');
                })), 'Only the selected portrait is in colour');
                const img = portraits.nth(i).locator('img');
                if (await img.count()) await img.evaluate(image => image.decode());
                const bounds = await rail.boundingBox(), active = await portraits.nth(i).boundingBox();
                assert.ok(active.x >= bounds.x-1 && active.x+active.width <= bounds.x+bounds.width+1);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            }
            await selected(0);
            const next = page.locator('[data-rail-next=team-rail]');
            const previous = page.locator('[data-rail-prev=team-rail]');
            for (const button of [previous,next]) {
                const style = await button.evaluate(b => {
                    const arrow = getComputedStyle(b, '::before');
                    return [arrow.display, parseFloat(arrow.width), arrow.transform];
                });
                assert.ok(['block','inline-block'].includes(style[0]) && style[1] >= 10 && style[2] !== 'none');
            }
            if (width === 375) {
                await rail.scrollIntoViewIfNeeded();
                const session = await page.context().newCDPSession(page);
                const r = await rail.boundingBox();
                const touch = (type, dx) => session.send('Input.dispatchTouchEvent', { type,
                    touchPoints: type === 'touchEnd' ? [] : [{x:r.x + 155 + dx,y:r.y + 100}] });
                async function swipe(distance) {
                    await touch('touchStart',0);
                    for (let n=1; n<=6; n++) {
                        await page.waitForTimeout(32);
                        await touch('touchMove',distance*n/6);
                    }
                    await page.waitForTimeout(100);
                    await touch('touchEnd');
                }
                await swipe(-90);
                await selected(1);
                await swipe(70);
                await selected(0);
            }
            for (let step=1; step<=profiles.length; step++) {
                await click(next);
                await selected(step % profiles.length);
            }
            await click(previous);
            await selected(profiles.length - 1);
            await click(next);
            await selected(0);
            for (let i=1; i<profiles.length; i++) {
                await click(dots.nth(i));
                await selected(i);
            }
            await portraits.last().press('Home');
            await selected(0);
            await portraits.first().press('End');
            await selected(profiles.length - 1);
            await portraits.last().press('Home');
            await selected(0);
            await portraits.first().press('ArrowRight');
            await selected(1);
            assert.ok(await portraits.nth(1).evaluate(el => el === document.activeElement));
            await portraits.nth(1).press('ArrowLeft');
            await selected(0);
            if (width === 743) {
                await click(dots.nth(3));
                await page.setViewportSize({width:744,height:844});
                await rail.locator('article:not([hidden])').nth(2).waitFor();
                await selected(3);
                await page.setViewportSize({width,height:844});
                await rail.locator('article:not([hidden])').nth(2).waitFor({state:'detached'});
                await selected(3);
                await click(dots.first());
            }
            for (const index of mobile ? [1] : [1, 2]) {
                await click(portraits.nth(index));
                await selected(index);
                await click(dots.first());
                await selected(0);
            }
        } else {
            for (const [i,profile] of profiles.entries()) await verifyBio(rail.locator('.team-slide__body').nth(i), profile);
        }
        assert.deepEqual(errors, []);
        console.log('PASS homepage team', profiles.length, 'profiles', width, js ? 'enhanced' : 'without JavaScript');
    } finally { await page.close(); }
}

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const width of [375,390,743,744,1440]) await verify(browser,width,true);
        for (const width of [375,1440]) {
            await verify(browser,width,false);
            for (const team of teams.slice(1)) {
                await verify(browser,width,true,team);
                await verify(browser,width,false,team);
            }
        }
    } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
