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
        const resetHeaders = [];
        page.on('response', response => {
            if (response.request().resourceType() === 'document' && response.status() === 200 &&
                new URL(response.url()).pathname === '/reset-password') resetHeaders.push(response.headers());
        });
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
        await load('/account/therapy/sample/receipt');
        assert.equal(new URL(page.url()).pathname, '/login');
        await load('/account/therapy');
        assert.equal(new URL(page.url()).pathname, '/login');
        for (const path of ['/register', '/forgot-password', '/reset-password', '/login']) {
            await load(path);
            assert.equal(await page.locator('footer.site-footer,.support-fab').count(), 0);
            assert.ok(await page.locator('.auth-form input:not([type=hidden]), .auth-form textarea').evaluateAll(inputs =>
                inputs.length > 0 && inputs.every(input => input.labels.length &&
                    (input.type === 'checkbox' || input.getBoundingClientRect().height >= 44))));
            if (javaScriptEnabled && width === 1440 && ['/register', '/login'].includes(path)) {
                for (const size of [860, 861, 1119, 1120, width]) {
                    await page.setViewportSize({...viewport, width: size});
                    await dim(page);
                    assert.equal(await page.locator('.auth-visual').isVisible(), path === '/login' || size > 860);
                }
            }
            const passwords = page.locator('.auth-form input[type=password]');
            const fields = await passwords.count();
            assert.equal(await page.locator('.auth-password button').count(), javaScriptEnabled ? fields : 0);
            if (path === '/login') {
                await page.locator('#login-identifier').press('Tab');
                assert.equal(await page.evaluate(() => document.activeElement.id), 'login-password');
            }
            if (javaScriptEnabled) {
                for (const input of await passwords.all()) {
                    const id = await input.getAttribute('id');
                    const toggle = page.locator('button[aria-controls="' + id + '"]');
                    assert.ok((await toggle.boundingBox()).height >= 44);
                    // Keep the input locator stable while its type changes.
                    const field = page.locator('#' + id);
                    await field.fill('sample-only');
                    await toggle.press('Enter');
                    assert.equal(await field.getAttribute('type'), 'text');
                    assert.match(await toggle.getAttribute('aria-label'), /^Hide password/);
                    assert.equal(await passwords.count(), fields - 1);
                    await toggle.press('Space');
                    assert.equal(await field.getAttribute('type'), 'password');
                    assert.equal(await field.inputValue(), 'sample-only');
                    assert.ok(await toggle.evaluate(el => el === document.activeElement));
                    await field.fill('');
                }
            }
            const submit = await page.locator('.auth-form button[type=submit]').boundingBox();
            assert.ok(submit.y + submit.height + await page.evaluate(() => scrollY) <= viewport.height + 1, path + ' action below viewport');
        }
        // One invalid attempt per width plus one enhanced attempt stays below the real limiter.
        if (!javaScriptEnabled || width === 375) {
            await page.fill('#login-identifier', 'missing@example.test');
            await page.fill('#login-password', 'fixture-only');
            await Promise.all([page.waitForEvent('load'), page.locator('#login-password').press('Enter')]);
            assert.match(await page.locator('main [role=alert]').innerText(), /Invalid credentials/);
            assert.equal(await page.locator('.toast').count(), 0);
        }
        if (!javaScriptEnabled && width === 375) {
            // Exercise the server rule separately from native minlength validation.
            for (const route of ['/register', '/reset-password?token=example']) {
                await load(route);
                const next = await page.evaluate(() => {
                    const form = document.querySelector('form.auth-form');
                    const values = {name:'Example', email:'fixture@example.test', phone:'2025550123',
                        address:'Example Road', city:'Sample', pincode:'123456', password:'short', password_confirm:'short'};
                    for (const [key, value] of Object.entries(values)) {
                        if (form.elements.namedItem(key)) form.elements.namedItem(key).value = value;
                    }
                    if (form.elements.namedItem('accept_terms')) form.elements.namedItem('accept_terms').checked = true;
                    form.noValidate = true;
                    return form.action;
                });
                await Promise.all([page.waitForEvent('load'), page.locator('.auth-form button[type=submit]').press('Enter')]);
                assert.equal(page.url(),base + route);
                assert.equal(new URL(next).origin,base);
                assert.match(await page.locator('main [role=alert]').innerText(),/at least 6 characters/);
                assert.ok(await page.locator('.auth-form input[type=password]').evaluateAll(fields=>fields.every(input=>!input.value)));
            }
        }
        assert.ok(resetHeaders.length > 0 && resetHeaders.every(headers =>
            headers['referrer-policy'] === 'no-referrer' && /no-store/.test(headers['cache-control'])));
        await page.context().addCookies([{name: 'client_fixture', value: customer, url: base}]);
        db.orders = {private: {...receipt, id: 'private', customer_email: 'other@example.test'}};
        db.therapy_sessions = {};
        await load('/account/dashboard');
        await account('Therapy requests', '/account/therapy');
        if (javaScriptEnabled && width === 1440) {
            await require('./pointer-feedback.cjs')(page, page.locator('.account-nav a[href="/account/therapy"]'), false);
        }
        assert.equal(await page.locator('.therapy-request').count(), 0);
        await load(orders);
        assert.equal(await page.locator('.receipt-empty').count(), 1);
        stage('direct customer menu, scripts=' + javaScriptEnabled);
        const utility = page.locator('#primary-nav .navigation-drawer__utility');
        await page.locator('.menu-toggle').press('Enter');
        assert.deepEqual(await utility.locator('a').evaluateAll(links => links.map(a => a.getAttribute('href'))),
            ['/contact', '/account/therapy', '/logout']);
        assert.equal(await page.locator('a[href="/cart"], #primary-nav a[href^="/admin"]').count(), 0);
        await navigate('.navigation-drawer__utility a[href="/account/therapy"]', '/account/therapy');
        await account('Therapy requests', '/account/therapy');
        assert.equal(await utility.locator('[aria-current="page"]').getAttribute('href'), '/account/therapy');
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
        assert.match(await page.locator('.therapy-fee').innerText(), /INR 215\.00/);
        const phone = page.getByLabel('Indian mobile number for Cashfree');
        assert.ok((await phone.boundingBox()).height >= 44);
        assert.ok(await phone.evaluate(input => input.required && !!document.getElementById(input.getAttribute('aria-describedby'))));
        const therapy = '/account/therapy';
        const payment = (id, overrides = {}) => {
            const user = overrides.user_id ?? 'sample';
            return {...db.therapy_sessions.sample, id, user_id: user, campaign_title: 'Private programme ' + id,
                payment_status: 'paid', payment_provider: 'cashfree', payment_mode: 'live', payment_id: '7654321234',
                order_id: 'cf_' + require('node:crypto').createHash('sha256').update(id + ':' + user).digest('hex').slice(0,32),
                created_at: '2026-01-01', fee_paise: 123405, fee_description: 'Sensitive description', ...overrides};
        };
        const pending = {payment_status: 'pending', payment_id: ''};
        db.therapy_sessions = {
            pending: payment('pending', pending), expired: payment('expired', {...pending, starts_at: 1}),
            waiting: payment('waiting'), cancelled: payment('cancelled', {status: 'cancelled'}),
            test: payment('test', {payment_mode: 'test', status: 'confirmed'}),
            private: payment('private', {user_id: 'another'}), invalid: payment('invalid', {order_id: 'unknown'})
        };
        await load(therapy + '/pending/cashfree-return?payment_status=SUCCESS');
        const article = id => page.locator('article.therapy-request').filter({hasText: 'Private programme ' + id});
        assert.match(await article('pending').innerText(), /Awaiting payment verification/);
        assert.equal(await article('pending').getByRole('button',{name: 'Resume checkout'}).count(), 1);
        assert.equal(await article('expired').locator('form[action$="/pay"]').count(), 0);
        assert.equal(await article('expired').locator('form[action$="/verify"]').count(), 1);
        assert.equal(await article('waiting').locator('form').count(), 0);
        assert.match(await article('waiting').innerText(), /Awaiting a confirmed time/);
        assert.equal(await article('cancelled').locator('[href$="/receipt"]').count(), 1);
        assert.equal(await article('invalid').locator('[href$="/receipt"]').count(), 0);
        assert.equal(await article('private').count(), 0);
        assert.doesNotMatch(await page.content(), /7654321234|cf_[0-9a-f]{32}/);
        const verify = article('pending').getByRole('button',{name: 'Check payment status'});
        if (javaScriptEnabled && width === 1440) {
            await verify.scrollIntoViewIfNeeded();
            await page.mouse.move(1,1);
            const before = await verify.boundingBox();
            const edge = () => article('pending').evaluate(el => getComputedStyle(el).borderTopColor);
            const resting = await edge();
            await verify.hover();
            assert.notEqual(await edge(),resting);
            assert.deepEqual(await verify.boundingBox(),before,'feedback must not shift a payment action');
        }
        await Promise.all([page.waitForEvent('load'),verify.press('Enter')]);
        assert.match(await page.locator('.account-feedback').innerText(), /awaiting verification/);
        assert.equal(db.therapy_sessions.pending.payment_status, 'pending');
        for (const id of ['pending','private','invalid']) {
            const response = await page.goto(base + therapy + '/' + id + '/receipt?payment_status=paid');
            assert.equal(response.status(),404);
        }
        await load(therapy);
        for (const id of ['waiting','test']) {
            const path = therapy + '/' + id + '/receipt';
            const [response] = await Promise.all([page.waitForResponse(base + path),
                navigate('.therapy-request a[href="' + path + '"]', path)]);
            assert.match(response.headers()['cache-control'], /private/);
            assert.match(response.headers()['cache-control'], /no-store/);
            await account('Service payment receipt', therapy);
            const sheet = await page.locator('.invoice-sheet').innerText();
            assert.match(sheet, /INR 1,234.05/);
            assert.match(sheet, /Ending in 1234/);
            assert.equal(sheet.includes('Sandbox simulation'), id === 'test');
            assert.doesNotMatch(await page.content(), /7654321234|cf_[0-9a-f]{32}|Private programme|Sensitive description/);
            assert.equal(await print.isVisible(), javaScriptEnabled);
            if (javaScriptEnabled) {
                await page.evaluate(() => { window.print = () => { window.printRequested = true; }; });
                await print.press('Enter');
                assert.ok(await page.evaluate(() => window.printRequested));
            }
            await page.emulateMedia({media:'print'});
            assert.equal(await page.locator('.invoice-page .no-print:visible, .account-nav:visible, .site-header:visible, .support-panel:visible').count(), 0);
            assert.ok(await page.locator('.invoice-totals').isVisible());
            await page.emulateMedia({media:'screen'});
            await navigate('.invoice-sheet .account-back', therapy);
        }
        for (const suffix of ['', '/invoice']) {
            const response = await page.goto(base + '/account/orders/private' + suffix);
            assert.equal(response.status(), 404);
        }
        await load(orders);
        await page.locator('.menu-toggle').press('Enter');
        // Stop injecting a synthetic user before invoking the real session logout.
        await page.context().clearCookies({name: 'client_fixture'});
        await navigate('.navigation-drawer__utility a[href="/logout"]', '/login');
        await load('/account/therapy');
        assert.equal(new URL(page.url()).pathname, '/login');
        await page.context().close();
    }
    console.log(width, 'PASS authentication, customer navigation, payment recovery, private service receipts, invoice, installation and phone input with and without scripts');
};
