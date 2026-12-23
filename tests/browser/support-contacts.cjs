// Run via node tests/browser/cashfree-settings.cjs handoff. The shared harness blocks non-loopback traffic.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function supportContacts({browser, p, base, owner, width, go, dim, db, errors, writes, stage}) {
    const path = '/admin/settings', endpoint = path + '/save';
    const a = '+12025550101', b = '+12025550102', c = '+12025550103', phone = '+12025550104';
    const record = () => db.settings.app_settings;
    const menu = {version: 1, draft: [{key:'home',label:'Private draft label',group:'',visible:true,footer:false}],
        published:null, previous:null, can_restore:false};
    record().site_navigation = structuredClone(menu);
    const picker = '#support-whatsapp', channels = '#clinic-whatsapp', form = '#contact-channels form';
    const read = page => page.locator(form).evaluate(el => Object.fromEntries(new FormData(el)));
    const load = async (page, selected) => {
        await go(page, path);
        await dim(page);
        assert.equal(await page.inputValue(picker), selected);
        assert.ok(await page.locator(picker).evaluate(el => el.getBoundingClientRect().height >= 44));
        assert.equal(await page.locator(form).evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
    };
    const save = async (page, expected) => {
        const [response] = await Promise.all([
            page.waitForResponse(r => r.url() === base + endpoint && r.request().method() === 'POST'),
            page.waitForEvent('load'), page.locator(form + ' button[type=submit]').press('Enter')
        ]);
        assert.equal(response.status(), 302);
        const sent = new URLSearchParams(response.request().postData());
        assert.equal(sent.get('support_whatsapp'), expected);
        assert.ok(sent.get('_csrf') && sent.get('contact_revision'));
        assert.equal(record().support_whatsapp, expected);
        assert.deepEqual(record().clinic_phones, [phone]);
        assert.equal(record().module_blog, '1');
        assert.deepEqual(record().site_navigation, menu);
        assert.ok(!(await page.content()).includes('Private draft label'));
        assert.equal(await page.inputValue(picker), expected);
    };
    const reject = async fields => {
        const before = JSON.stringify(db);
        const response = await p.evaluate(async ({url, fields}) => {
            const result = await fetch(url, {method: 'POST', body: new URLSearchParams(fields)});
            return [result.status, new URL(result.url).pathname];
        }, {url: endpoint, fields});
        assert.deepEqual(response, [200, path]);
        assert.ok(JSON.stringify(db) === before, 'a rejected form changed a record or wrote an audit event');
    };

    stage('legacy choice, missing choice, empty and explicitly disabled');
    await load(p, '');
    Object.assign(record(), {clinic_phones: [phone], clinic_whatsapp: [a, b], support_whatsapp: c});
    await load(p, '');
    assert.match(await p.locator('#support-whatsapp-status').innerText(), /unavailable/i);
    record().support_whatsapp = '';
    await load(p, '');
    delete record().support_whatsapp;
    await load(p, a);
    const stale = await read(p);
    assert.equal(stale.support_whatsapp, a);

    stage('keyboard selection, reordering and normalization');
    await p.locator(channels).press('Tab');
    assert.ok(await p.locator(picker).evaluate(el => el === document.activeElement));
    await p.keyboard.press('End');
    assert.equal(await p.inputValue(picker), b);
    await p.fill(channels, [b, a, '+1 (202) 555-0103', c].join('\n'));
    assert.equal(await p.inputValue(picker), b);
    assert.deepEqual(await p.locator(picker + ' option').evaluateAll(options => options.map(o => o.value)), ['', b, a, c]);
    await p.locator(picker).press('End');
    await save(p, c);
    assert.deepEqual(record().clinic_whatsapp, [b, a, c]);

    stage('guest revalidation uses only an approved topic and the current destination');
    const guest = await browser.newPage({viewport:{width,height:844}, serviceWorkers:'block'});
    await guest.route('**/*', route => route.request().url().startsWith(base+'/') ? route.continue() : route.abort());
    await go(guest, '/contact');
    const confirm = async (extra, status, expected = null) => {
        const before = writes();
        const response = await guest.evaluate(async changes => {
            const params = {intent:'handoff',topic:'fees',_csrf:document.querySelector('#support-form [name=_csrf]').value,...changes};
            const reply = await fetch('/support/ask', {method:'POST',body:new URLSearchParams(params)});
            return {status:reply.status,data:await reply.json(),cache:reply.headers.get('cache-control')};
        },extra);
        assert.equal(response.status,status);
        assert.match(response.cache,/no-store/);
        if (expected) assert.deepEqual(response.data, {url:expected});
        else assert.deepEqual(Object.keys(response.data), ['error']);
        assert.equal(writes(),before,'rechecking a destination must not save a chat, ticket or setting');
    };
    const askForHelp = async enabled => {
        const result = await guest.evaluate(async () => {
            const r = await fetch('/support/ask', {method:'POST',body:new URLSearchParams({message:'WhatsApp for fees'})});
            return r.json();
        });
        assert.equal(result.response_mode,'unavailable','Without a model key, offer real actions only');
        assert.ok(result.error && !result.reply);
        assert.ok(result.actions.some(a=>a.type==='navigate' && a.path==='/contact'));
        const handoffs = result.actions.filter(a=>a.type==='whatsapp');
        assert.deepEqual(handoffs, enabled ? [{type:'whatsapp', label:'Continue on WhatsApp', topic:'fees'}] : []);
        assert.ok(!JSON.stringify(result).includes('wa.me/'));
    };
    await askForHelp(true);
    const suffix = '?text='+encodeURIComponent('Hello, I would like help with fees or payment.');
    await confirm({},200,'https://wa.me/'+c.slice(1)+suffix);
    await confirm({_csrf:''},419);
    await confirm({topic:'not-a-topic'},409);
    await confirm({message:'Do not forward this text'},422);
    record().module_campaigns='0';
    await confirm({topic:'programmes'},409);
    record().module_campaigns='1';
    record().support_whatsapp=b;
    await confirm({},200,'https://wa.me/'+b.slice(1)+suffix);
    record().support_whatsapp=c;

    stage('unlisted number, missing CSRF and stale revision');
    const current = await read(p);
    const count = writes();
    await reject({...current, support_whatsapp: phone});
    await reject({...current, _csrf: '', support_whatsapp: ''});
    assert.equal(writes(), count);
    await reject(stale);

    stage('removed selection is disabled, public list stays intact');
    await p.fill(channels, b + '\n' + a);
    assert.equal(await p.inputValue(picker), '');
    assert.match(await p.locator('#support-whatsapp-status').innerText(), /removed/i);
    await save(p, '');
    await confirm({},409);
    await askForHelp(false);
    await guest.close();
    assert.deepEqual(record().clinic_whatsapp, [b, a]);
    await p.fill(channels, a + '\n' + b);
    assert.equal(await p.inputValue(picker), '');

    stage('native no-script selection and explicit off');
    const context = await browser.newContext({viewport: {width, height: 844}, javaScriptEnabled: false, serviceWorkers: 'block'});
    await context.route('**/*', r => r.request().url().startsWith(base + '/') ? r.continue() : r.abort());
    await context.addCookies([{name: 'owner_fixture', value: owner, url: base}]);
    const native = await context.newPage();
    native.on('pageerror', e => errors.push(e.message));
    await load(native, '');
    const before = writes();
    await native.selectOption(picker, a);
    await native.fill(channels, b);
    await Promise.all([native.waitForEvent('load'), native.locator(form + ' button[type=submit]').click()]);
    assert.match(await native.locator('#contact-channels [role=alert]').innerText(), /listed WhatsApp/);
    assert.equal(writes(), before);
    await native.selectOption(picker, a);
    await save(native, a);
    assert.equal(await native.locator('#contact-channels [role=status].flash').innerText(), 'Contact channels saved.');
    await native.selectOption(picker, '');
    await native.fill(channels, b);
    await save(native, '');
    assert.deepEqual(record().clinic_whatsapp, [b]);
    stage('guarded settings share the canonical revision with the private menu');
    await native.fill('#fee-shared-inclusions', 'Synthetic consultation');
    await Promise.all([native.waitForEvent('load'), native.getByRole('button',{name:'Save general inclusions'}).click()]);
    assert.deepEqual(record().consultation_inclusions, ['Synthetic consultation']);
    assert.equal(await native.locator('#consultation-catalogue .flash').innerText(), 'Consultation catalogue saved.');
    stage('booking schedule, price and pay-online controls');
    const schedule = native.locator('#booking-schedule');
    const toggle = schedule.locator('[name=enabled][type=checkbox]');
    assert.equal(await toggle.isChecked(), false);
    await toggle.check();
    await schedule.locator('[name=interval_minutes]').fill('20');
    await schedule.locator('[name=focus]').fill('Nutrition\nEveryday habits');
    await schedule.locator('[name=verification]').selectOption('whatsapp');
    await schedule.locator('[name=closures]').fill('2028-02-29');
    const saveSchedule = async () => Promise.all([native.waitForEvent('load'), schedule.locator('button[type=submit]').click()]);
    await saveSchedule();
    assert.equal(record().booking_schedule.enabled,true);
    assert.equal(record().booking_schedule.verification,'whatsapp');
    assert.deepEqual(record().booking_schedule.focus,['Nutrition','Everyday habits']);
    assert.equal(await schedule.locator('[name=verification]').inputValue(),'whatsapp');
    assert.deepEqual(record().booking_schedule.closures,['2028-02-29']);
    assert.equal(await schedule.locator('[name=interval_minutes]').inputValue(),'20');
    assert.ok(await schedule.evaluate(el => el.scrollWidth <= el.clientWidth+1));
    await schedule.locator('[name=closures]').fill('2028-02-31');
    await saveSchedule();
    assert.match(await native.locator('#consultation-catalogue [role=alert]').innerText(), /valid closed dates/);
    assert.deepEqual(record().booking_schedule.closures,['2028-02-29']);
    await native.locator('.fee-editor summary').last().click();
    await native.fill('#fee-title-new','Sample visit');
    await native.fill('#fee-badge-new','New visits');
    await native.fill('#fee-amount-new','700');
    await native.selectOption('#fee-status-new','published');
    const editor = native.locator('.fee-editor').last();
    const payment = editor.locator('[name=payment_enabled][type=checkbox]');
    assert.equal(await payment.isChecked(),false);
    await payment.check();
    await Promise.all([native.waitForEvent('load'),editor.locator('button[type=submit]').click()]);
    const fee = record().consultation_fees.find(f=>f.title==='Sample visit');
    assert.equal(fee.payment_enabled,true);
    assert.equal(fee.amount_minor,70000);
    assert.equal(fee.badge,'New visits');
    assert.ok(await native.locator('.fee-editor').filter({hasText:'Sample visit'}).locator('[name=payment_enabled][type=checkbox]').isChecked());
    assert.equal(record().booking_schedule.interval_minutes,20);
    await native.fill('#foundation-customers-min', '42');
    await Promise.all([native.waitForEvent('load'), native.getByRole('button',{name:'Save Foundation figure'}).click()]);
    assert.equal(record().foundation_customers_min, 42);
    assert.deepEqual(record().site_navigation, menu);
    await context.close();
    const events = Object.values(db.audit_events || {});
    assert.equal(events.filter(e=>e.event==='settings.save').length,8);
    assert.equal(events.filter(e=>e.event==='agent.run').length,2);
    assert.equal(events.length,10);
    console.log(width, 'PASS owner Support destination, keyboard, mobile layout, no-JS, removal, explicit off and revision guards');
};
