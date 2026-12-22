// Run via node tests/browser/cashfree-settings.cjs customer to share the isolated PHP router.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function customerPages({browser, base, width, customer, go, dim, db, errors, stage}) {
    const viewport = {width, height: width === 1440 ? 1000 : 844};
    const orders = '/account/dashboard/orders', detail = '/account/orders/fixture';
    const receipt = {
        supplier: {trade_name: 'Original supplier', gstin: 'EXAMPLE'},
        id: 'fixture', customer_email: 'sample@example.test', status: 'delivered',
        shipping_address: '24 Example Road', shipping_city: 'Sample City', shipped_at: '2026-01-07',
        tracking_id: 'TRACK1234567890', invoice_number: 'INV-2026-001', invoice_date: '2026-01-05',
        total: 1200, taxable_value: 1200, items: [{name: 'Historical item', qty: 1, line_total: 1200}],
        tax_lines: [{name: 'Historical item', qty: 1, taxable_value: 1200, gross_value: 1200}]
    };
    for (const javaScriptEnabled of [true, false]) {
        const page = await browser.newPage({viewport, javaScriptEnabled, serviceWorkers: 'block',
            hasTouch: width < 744, reducedMotion: 'reduce'});
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => route.request().url().startsWith(base + '/') ? route.continue() : route.abort());
        const load = async path => {
            stage(path + ' scripts=' + javaScriptEnabled);
            await go(page, path);
            await page.evaluate(() => document.fonts.ready);
            await dim(page);
        };
        const navigate = async (selector, path) => {
            await Promise.all([page.waitForURL(base + path), page.locator(selector).press('Enter')]);
            await dim(page);
        };
        const account = async (label, active) => {
            assert.ok((await page.title()).startsWith(label + ' – '));
            assert.equal(await page.locator('.account-nav [aria-current]').getAttribute('href'), active);
            assert.ok(await page.locator('.account-nav a').evaluateAll(links =>
                links.length === 4 && links.every(link => {
                    const r = link.getBoundingClientRect();
                    return r.left >= 0 && r.right <= innerWidth + 1 && r.height >= 44;
                })));
        };
        await load('/account/therapy');
        assert.equal(new URL(page.url()).pathname, '/login');
        for (const path of ['/register', '/forgot-password', '/reset-password', '/login']) {
            await load(path);
            assert.equal(await page.locator('footer.site-footer,.support-fab').count(), 0);
            assert.ok(await page.locator('.auth-form input:not([type=hidden]), .auth-form textarea').evaluateAll(inputs =>
                inputs.length > 0 && inputs.every(input => input.labels.length &&
                    (input.type === 'checkbox' || input.getBoundingClientRect().height >= 44))));
            const submit = await page.locator('.auth-form button').boundingBox();
            assert.ok(submit.y + submit.height <= viewport.height + 1, path + ' action below viewport');
        }
        // One invalid attempt per width plus one enhanced attempt stays below the real limiter.
        if (!javaScriptEnabled || width === 375) {
            await page.fill('#login-identifier', 'missing@example.test');
            await page.fill('#login-password', 'fixture-only');
            await Promise.all([page.waitForEvent('load'), page.locator('#login-password').press('Enter')]);
            assert.match(await page.locator('main [role=alert]').innerText(), /Invalid credentials/);
            assert.equal(await page.locator('.toast').count(), 0);
        }
        await page.context().addCookies([{name: 'client_fixture', value: customer, url: base}]);
        db.orders = {private: {...receipt, id: 'private', customer_email: 'other@example.test'}};
        db.therapy_sessions = {};
        await load('/account/dashboard');
        await account('Therapy requests', '/account/therapy');
        assert.equal(await page.locator('.therapy-request').count(), 0);
        await load(orders);
        assert.equal(await page.locator('.receipt-empty').count(), 1);
        db.orders.fixture = receipt;
        await load(orders);
        await account('Past receipts', orders);
        assert.equal(await page.locator('.receipt-list tbody tr').count(), 1);
        assert.ok(await page.locator('.receipt-list a').evaluateAll(links => links.every(link =>
            link.getBoundingClientRect().right <= innerWidth + 1)));
        await navigate('.receipt-list a[href="' + detail + '"]', detail);
        await account('Order details', orders);
        await navigate('.order-card__actions a[href$="/invoice"]', detail + '/invoice');
        await account('Tax invoice', orders);
        const table = page.getByRole('region', {name: 'Invoice items and taxes'});
        assert.equal(await table.getAttribute('tabindex'), '0');
        assert.match(await page.locator('.invoice-parties').innerText(), /Original supplier/);
        assert.ok((await page.title()).endsWith(' – Service website'));
        const guide = page.locator('.invoice-guide');
        if (javaScriptEnabled) {
            for (const size of [861, 1024, 1025, width]) {
                await page.setViewportSize({...viewport, width: size});
                const overflow = await table.evaluate(el => el.scrollWidth > el.clientWidth);
                await guide.waitFor({state: overflow ? 'visible' : 'hidden'});
            }
        } else {
            assert.ok(await guide.isVisible());
        }
        if (width < 744) {
            await table.press('ArrowRight');
            // Poll the browser's native keyboard scroll even when page scripts are disabled.
            for (let tries = 0; tries < 20 && !(await table.evaluate(el => el.scrollLeft)); tries++) {
                await new Promise(resolve => setTimeout(resolve, 50));
            }
            assert.ok(await table.evaluate(el => el.scrollLeft > 0));
        }
        const print = page.locator('[data-print-invoice]');
        assert.equal(await print.isVisible(), javaScriptEnabled);
        if (javaScriptEnabled) {
            await page.evaluate(() => { window.print = () => { window.printRequested = true; }; });
            await print.press('Enter');
            assert.ok(await page.evaluate(() => window.printRequested));
        }
        await page.emulateMedia({media: 'print'});
        assert.equal(await page.locator('.invoice-page .no-print:visible, .account-nav:visible, .site-header:visible').count(), 0);
        assert.ok(await page.locator('.invoice-totals').isVisible());
        await page.emulateMedia({media: 'screen'});
        await navigate('.invoice-sheet .account-back', detail);
        await navigate('.account-content .account-back', orders);
        await load('/account/dashboard/install');
        await account('Install app', '/account/dashboard/install');
        assert.equal(await page.locator('#pwa-install-action').isVisible(), false);
        db.therapy_sessions = {sample: {id: 'sample', user_id: 'sample', campaign_title: 'Team coaching',
            status: 'approved', starts_at: Math.floor(Date.now() / 1000) + 3600, timezone: 'Asia/Kolkata',
            fee_paise: 21500, eligible_fee: 21500, fee_description: 'Programme fee', payment_status: 'offered'}};
        await load('/account/therapy');
        const phone = page.getByLabel('Indian mobile number for Cashfree');
        assert.ok((await phone.boundingBox()).height >= 44);
        assert.ok(await phone.evaluate(input => input.required && !!document.getElementById(input.getAttribute('aria-describedby'))));
        for (const suffix of ['', '/invoice']) {
            const response = await page.goto(base + '/account/orders/private' + suffix);
            assert.equal(response.status(), 404);
        }
        await page.context().close();
    }
    console.log(width, 'PASS authentication, customer navigation, receipt ownership, invoice, installation and phone input with and without scripts');
};
