// Run with node tests/browser/cashfree-settings.cjs programme-auth.
// Only the dedicated programme-auth mode may make the following in-memory mutations.
'use strict';
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {randomBytes} = require('node:crypto');

exports.mutation = ({body, db, ok, reject}) => {
    const {action, collection, record, address} = body;
    if (action === 'register_customer' && collection === 'users' &&
        record?.role === 'customer' && record.email === 'new@example.test' &&
        record.password_hash && record.accepted_terms_at && address?.is_default === true &&
        !Object.values(db.users).some(user => user.email === record.email)) {
        db.users[record.id] = record;
        db.addresses = {[record.id]:address};
        return ok({});
    }
    if (action === 'upsert' && record?.status === 'pending') {
        if (collection === 'mail_queue' && record.type === 'welcome' && record.to === 'new@example.test' && !db.mail_queue) {
            db.mail_queue = {[record.id]:record};
            return ok({record});
        }
        if (collection === 'mail_outbox' && record.source === 'welcome' && record.to_email === 'new@example.test' &&
            db.mail_queue?.[record.queue_id] && !db.mail_outbox) {
            db.mail_outbox = {[record.id]:record};
            return ok({record});
        }
    }
    // SMTP is intentionally absent. The real mail service records the failed delivery attempt.
    if (action === 'upsert' && collection === 'mail_queue' && record?.status === 'failed' &&
        db.mail_queue?.[record.id]?.status === 'pending' && record.failed_at &&
        record.last_error === 'Email delivery is not configured.' &&
        Object.keys(record).every(key => ['id','status','last_error','failed_at'].includes(key))) {
        Object.assign(db.mail_queue[record.id], record);
        return ok({record:db.mail_queue[record.id]});
    }
    return reject();
};

exports.check = async ({browser, base, width, go, dim, db, errors, stage}) => {
    const slug = 'demo-' + width, programme = '/campaigns/' + slug, target = programme + '#campaign-enquiry';
    const query = '?programme=' + slug, login = '/login' + query, register = '/register' + query;
    const password = randomBytes(16).toString('hex');
    const password_hash = execFileSync('php', ['-r', 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);'],
        {env:{PATH:process.env.PATH}, input:password, encoding:'utf8'});
    db.users = {
        sample:{id:'sample', role:'customer', email:'sample@example.test', name:'Test customer', password_hash},
        owner:{id:'owner', role:'admin', email:'owner@example.test', name:'Test owner', password_hash},
    };
    db.therapy_sessions = {};
    db.campaign_pages = {
        active:{id:'active', slug, title:'Public coaching', status:'published'},
        draft:{id:'draft', slug:'details-' + width, title:'Unpublished coaching', status:'draft'},
    };
    const context = await browser.newContext({viewport:{width, height:844}, javaScriptEnabled:width !== 375,
        hasTouch:width < 744, reducedMotion:'reduce', serviceWorkers:'block'});
    context.on('page', tab => tab.on('pageerror', e => errors.push(e.message)));
    context.setDefaultTimeout(8000);
    await context.route('**/*', r => {
        const url = new URL(r.request().url());
        if (url.origin !== base) return r.abort();
        // These two ordinary landings are outside the fixture router. Assert the real 302 below.
        if (url.pathname === '/admin' || url.pathname === '/') return r.fulfill({contentType:'text/html', body:'<main>Landing</main>'});
        return r.continue();
    });
    const page = await context.newPage();
    const follow = async (selector, path) => {
        const link = page.locator(selector);
        assert.equal(await link.getAttribute('href'), path);
        await Promise.all([page.waitForURL(base + path), width < 744 ? link.tap() : link.press('Enter')]);
        await dim(page);
    };
    const submit = async (action, location) => {
        const form = page.locator('form.auth-form');
        assert.equal(await form.getAttribute('action'), action);
        const [response] = await Promise.all([
            page.waitForResponse(r => r.request().method() === 'POST' && r.url() === base + action),
            page.waitForEvent('load'), form.locator('button[type=submit]').press('Enter'),
        ]);
        assert.equal(response.status(), 302);
        assert.equal(response.headers().location, location);
        if (location === target) {
            assert.equal(page.url(), base + target);
            await page.locator('#campaign-enquiry form').waitFor();
            assert.equal(await page.locator('#campaign-enquiry a[href^="/login"]').count(), 0);
            await dim(page);
        }
    };
    const signIn = async (email, expected, secret = password) => {
        await page.fill('#login-identifier', email);
        await page.fill('#login-password', secret);
        await submit(login, expected);
    };
    const signUp = async (action, expected, mismatch = false) => {
        const values = {name:'Test customer', email:'new@example.test', phone:'2025550123', address:'Example Road',
            city:'Test City', pincode:'123456', password, password_confirm:mismatch ? 'different-password' : password};
        for (const [field, value] of Object.entries(values)) await page.fill('#register-' + field, value);
        await page.check('[name=accept_terms]');
        await submit(action, expected);
        if (mismatch) {
            assert.equal(db.mail_queue, undefined);
            assert.equal(Object.keys(db.users).length, 2);
            return;
        }
        const user = Object.values(db.users).find(row => row.email === values.email);
        assert.equal(user?.role, 'customer');
        assert.equal(db.addresses[user.id].city, values.city);
        const [welcome] = Object.values(db.mail_queue);
        assert.equal(welcome.status, 'failed');
        assert.match(welcome.last_error, /not configured/i);
        assert.equal(Object.values(db.mail_outbox)[0].queue_id, welcome.id);
    };
    try {
        if (width === 1440) {
            stage('Google attempt keeps its own local destination, denial and replay');
            db.secrets = {app_secrets:{id:'app_secrets', google_client_id:'fixture-client', google_client_secret:'fixture-only'}};
            await go(page, login);
            const start = await page.locator('.btn-google').getAttribute('href');
            assert.equal(start, '/auth/google' + query);
            // Inspect the local redirect only. Never follow it to a provider.
            const redirect = await context.request.get(base + start, {maxRedirects:0});
            assert.equal(redirect.status(), 302);
            const provider = new URL(redirect.headers().location);
            assert.equal(provider.hostname, 'accounts.google.com');
            assert.ok(!provider.href.includes(slug));
            const state = provider.searchParams.get('state');
            assert.ok(state);
            const callback = base + '/auth/google/callback?error=access_denied&programme=demo-2&state=' + state;
            await page.goto(callback);
            assert.equal(page.url(), base + login);
            await page.goto(callback);
            assert.equal(page.url(), base + '/login');
            delete db.secrets;
        }
        stage('programme sign-in and registration links');
        await go(page, programme);
        await follow('#campaign-enquiry a[href^="/login"]', login);
        await follow('.auth-footer a[href^="/register"]', register);
        if (width === 390) {
            stage('registration from a programme');
            await signUp(register, register, true);
            await signUp(register, target);
            return;
        }
        await follow('.auth-footer a[href^="/login"]', login);
        // Distribute five password attempts across viewports to exercise the production rate limiter.
        if (width === 375) {
            stage('failed password retains programme without scripts');
            await signIn('sample@example.test', login, 'incorrect');
            assert.match(await page.locator('main [role=alert]').innerText(), /Invalid credentials/);
        }
        if (width === 1440) {
            stage('a second tab cannot change the first tab’s destination');
            db.campaign_pages.other = {id:'other', slug:'demo-2', title:'Another option', status:'published'};
            const other = await context.newPage();
            await go(other, '/campaigns/demo-2');
            await other.locator('#campaign-enquiry a[href="/login?programme=demo-2"]').press('Enter');
            await other.waitForURL(base + '/login?programme=demo-2');
            await other.close();
        }
        stage('password login from a programme');
        await signIn('sample@example.test', target);
        await page.context().clearCookies();
        if (width === 375) {
            stage('ordinary registration still returns home');
            await go(page, '/register');
            await signUp('/register', '/');
            return;
        }
        stage('administrators keep their own landing');
        await go(page, login);
        await signIn('owner@example.test', '/admin');
        await page.context().clearCookies();
        stage('unpublished and malformed targets are ignored');
        for (const search of ['', '?programme=details-' + width, '?programme=missing', '?programme=%2Fabout',
            '?programme=https%3A%2F%2Fexample.test', '?programme%5B%5D=' + slug]) {
            await go(page, '/login' + search);
            assert.equal(await page.locator('form.auth-form').getAttribute('action'), '/login');
            assert.equal(await page.locator('.auth-footer a[href^="/register"]').getAttribute('href'), '/register');
        }
        db.settings.app_settings.module_campaigns = '0';
        await go(page, login);
        assert.equal(await page.locator('form.auth-form').getAttribute('action'), '/login');
        db.settings.app_settings.module_campaigns = '1';
        stage('publication rechecked on submission');
        await go(page, login);
        db.campaign_pages.active.status = 'draft';
        await signIn('sample@example.test', '/account/dashboard');
        assert.equal(page.url(), base + '/account/therapy');
    } finally { await context.close(); }
};
