// Run with the approved Chromium fixture. All requests use synthetic, read-only PHP views.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync, mkdtempSync, rmSync} = require('node:fs');
const {tmpdir} = require('node:os');
const path = require('node:path');
const {chromium} = require('playwright');

const root = path.resolve(__dirname, '../..');
const origin = 'https://fixture.test';
const sessions = mkdtempSync(path.join(tmpdir(), 'admin-secondary-'));
const views = new Map();
function render(url) {
    const uri = url.pathname + url.search;
    if (!views.has(uri)) views.set(uri, execFileSync('php', [
        '-d', 'session.save_path=' + sessions, '-d', 'allow_url_fopen=0', '-d', 'disable_functions=curl_exec,mail',
        path.join(root, 'tests/fixtures/admin-secondary.php'), uri,
    ], {encoding: 'utf8', env: {PATH: process.env.PATH, BAPX_TEST_MODE: '1', APP_URL: origin}}));
    return views.get(uri);
}

async function checkTarget(page, id) {
    // Native fragment navigation can scroll both the document and the queue.
    await page.waitForFunction(async id => {
        const target = document.getElementById(id);
        if (!target || document.activeElement !== target) return false;
        const rect = target.getBoundingClientRect();
        const visible = document.elementFromPoint(rect.left + rect.width / 2, rect.top + 15);
        if (!target.contains(visible) || rect.top < 0 || rect.top + 100 >= innerHeight) return false;
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        return target.getBoundingClientRect().top === rect.top && document.activeElement === target;
    }, id);
    assert.equal(await page.evaluate(() => location.hash), '#' + id);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
}

async function test(browser, width, height) {
    const page = await browser.newPage({viewport: {width, height}, hasTouch: width < 744, serviceWorkers: 'block'});
    const errors = [];
    page.setDefaultTimeout(6000);
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin !== origin || request.method() !== 'GET') return route.abort();
        if (request.resourceType() === 'document') return route.fulfill({contentType:'text/html', body:render(url)});
        if (/^\/assets\/[a-z0-9\/-]+\.(js|css)$/i.test(url.pathname)) {
            const file = path.join(root, url.pathname);
            if (existsSync(file)) return route.fulfill({path:file});
        }
        return route.fulfill({status:404, body:''});
    });

    await page.goto(origin + '/admin/appointments');
    const filter = page.getByRole('searchbox');
    const pager = page.locator('.admin-table-pager');
    const visible = page.locator('tbody tr:visible');
    assert.equal(await visible.count(), 10);
    await pager.getByText('Next').press('Enter');
    assert.match(await visible.first().textContent(), /guest11@/);
    await pager.getByText('Next').press('Enter');
    assert.equal(await page.locator('.admin-table-pager :focus').textContent(), 'Previous');
    assert.equal(await visible.count(), 3);
    assert.equal(await pager.getByText('Next').isDisabled(), true);
    await pager.getByText('Previous').press('Enter');
    await pager.getByText('Previous').press('Enter');
    assert.equal(await page.locator('.admin-table-pager :focus').textContent(), 'Next');
    await pager.getByText('Next').click();
    await filter.fill('guest2');
    assert.equal(await visible.count(), 5);
    assert.equal(await pager.isVisible(), false);
    await filter.fill('guest1');
    assert.match(await visible.first().textContent(), /guest1@/);
    await pager.getByText('Next').click();
    assert.match(await visible.first().textContent(), /guest19@/);
    await filter.fill('no results');
    assert.equal(await visible.count(), 0);
    await filter.fill('');
    assert.equal(await visible.count(), 10);
    assert.match(await visible.first().textContent(), /Not recorded/);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
    for (const box of ['inbox', 'outbox']) {
        await page.goto(origin + '/admin/email-' + box);
        assert.equal(await page.locator('.admin-shortcuts a').count(), 2);
        const cells = await page.locator('tbody td:nth-child(4)').allTextContents();
        assert.deepEqual(cells, ['A'.repeat(176) + '...', 'A'.repeat(175) + '...', 'B'.repeat(177) + '...', 'Short ₹']);
        assert.ok(cells.every(value => Buffer.byteLength(value) <= 180));
    }

    for (const [route, panel, current] of [
        ['support-tickets', 'ticket-detail', 'current-ticket'], ['customers', 'customer-timeline', 'current-customer'],
    ]) {
        await page.goto(origin + '/admin/' + route + '?q=fixture&status=open');
        const record = page.locator('.crm-ticket').nth(3);
        if (width < 744) await record.tap();
        else await record.press('Enter');
        await checkTarget(page, panel);
        assert.equal(new URL(page.url()).searchParams.get('q'), 'fixture');
        if (route === 'support-tickets') assert.equal(new URL(page.url()).searchParams.get('status'), 'open');
        assert.equal(await record.getAttribute('aria-current'), 'page');
        await page.locator('.crm-return').press('Enter');
        await checkTarget(page, current);
        await record.press('Enter');
        await checkTarget(page, panel);
    }

    await page.getByRole('link', {name:/Open ticket/}).click();
    await checkTarget(page, 'ticket-detail');
    await page.getByRole('link', {name:/View customer timeline/}).click();
    await checkTarget(page, 'customer-timeline');
    await page.locator('.crm-timeline-event a[href^="/admin/therapy"]').click();
    await page.waitForSelector('#request-' + 'a'.repeat(32) + '[open]');
    for (const mode of ['outage', 'empty']) {
        await page.goto(origin + '/admin/customers?email=fixture@example.test&' + mode);
        const body = await page.locator('main').innerText();
        assert.equal(body.includes('temporarily unavailable'), mode === 'outage');
        assert.equal(body.includes('No matching records'), mode === 'empty');
        assert.equal(body.includes('No associated activity found'), mode === 'empty');
    }
    assert.deepEqual(errors, []);
    await page.close();
    console.log('Admin secondary views passed at ' + width + '×' + height);
}

(async () => {
    const browser = await chromium.launch({channel:'chrome', headless:true});
    try {
        for (const [width, height] of [[375,812], [390,844], [743,900], [744,900], [768,900], [769,900], [1440,960]]) {
            await test(browser, width, height);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; })
    .finally(() => rmSync(sessions, {recursive:true, force:true}));
