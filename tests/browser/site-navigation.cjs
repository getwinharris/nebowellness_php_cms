// Run via node tests/browser/cashfree-settings.cjs navigation to share its isolated PHP router.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function navigation({browser, p, base, width, go, dim, db, errors, writes, stage}) {
  const profile = '/admin/site-profile', endpoint = profile + '/save';
  const state = () => db.settings.app_settings.site_navigation;
  const doc = {title: 'Visitor guide', description: '', sections: [
    {id: '1234567890abcdef', type: 'hero', visible: true, content: {heading: 'Welcome', body: ''}}
  ]};
  const guide = {id: 'guide', version: 1, published: doc, previous: null, can_restore: false,
    draft: {...doc, title: 'Private draft title'}};
  db.cms_pages = {guide};
  const practitioner = {id: 'sample', slug: 'sample', name: 'Example practitioner', status: 'visible'};
  db.consultants = {sample: practitioner};
  const items = [
    {key: 'about', label: 'About the team', group: 'Discover', visible: true, footer: true},
    {key: 'services', label: 'Service guide', group: 'Discover', visible: true, footer: false},
    {key: 'page:guide', label: '', group: '', visible: true, footer: true},
    {key: 'team', label: 'Our practitioners', group: '', visible: true, footer: true},
    {key: 'support', label: 'Private hidden item', group: '', visible: false, footer: false}
  ];
  const guest = async javaScriptEnabled => {
    const page = await browser.newPage({viewport: {width, height: 844}, hasTouch: width < 744,
      javaScriptEnabled, serviceWorkers: 'block', reducedMotion: 'reduce'});
    await page.route('**/*', r => r.request().url().startsWith(base + '/') ? r.continue() : r.abort());
    page.on('pageerror', err => errors.push(err.message));
    page.setDefaultTimeout(6000);
    return page;
  };
  const publicPage = await guest(true);
  const checkMenu = async (page, destinations) => {
    await go(page, '/contact');
    await page.locator('.menu-toggle').press('Enter');
    const utility = page.locator('#primary-nav .navigation-drawer__utility');
    await utility.waitFor({state: 'visible'});
    assert.deepEqual(await utility.locator('a').evaluateAll(links => links.map(a => a.getAttribute('href'))),
      ['/contact', ...destinations]);
    assert.equal(await page.locator('a[href="/cart"]').count(), 0);
  };
  const follow = async (page, selector, destination) => {
    const [response] = await Promise.all([
      page.waitForEvent('response', r => r.request().isNavigationRequest() && r.url() === base + destination.split('#')[0]),
      page.locator(selector).click()
    ]);
    assert.equal(response.status(), 200);
    await page.waitForURL(base + destination);
    await dim(page);
  };
  stage('guest Login and owner Dashboard direct links');
  await checkMenu(publicPage, ['/login']);
  await follow(publicPage, '.navigation-drawer__utility a[href="/login"]', '/login');
  await checkMenu(p, ['/admin', '/logout']);
  await follow(p, '.navigation-drawer__utility a[href="/admin"]', '/admin');
  assert.equal(await p.locator('#admin-nav [aria-current="page"]').getAttribute('href'), '/admin');

  stage('default Programs and Blog branches, breakpoint focus, backdrop and destinations');
  await checkMenu(publicPage, ['/login']);
  const drawer = publicPage.locator('#navigation-drawer');
  const menu = publicPage.locator('.menu-toggle');
  const programs = drawer.locator('[aria-controls="menu-programs"]');
  const blog = drawer.locator('[aria-controls="menu-blog"]');
  const back = drawer.locator('.nav-back');
  await programs.press('Enter');
  assert.ok(await back.evaluate(e => e === document.activeElement));
  if (width === 1440) {
    await programs.focus();
    for (const w of [744, 743, 375, 1440]) {
      await publicPage.setViewportSize({width: w, height: 844});
      if (w < 744) await publicPage.waitForFunction(() => document.activeElement.matches('.nav-back'));
      assert.equal(await programs.isVisible(), w >= 744);
      assert.ok(await drawer.locator('#menu-programs a[href="/#programs"]').isVisible());
      await dim(publicPage);
    }
  }
  await back.press('Enter');
  assert.ok(await programs.evaluate(e => e === document.activeElement));
  await blog.press('Enter');
  assert.equal(await drawer.locator('#menu-programs').isHidden(), true);
  assert.deepEqual(await drawer.locator('#menu-blog a').evaluateAll(links => links.map(a => a.getAttribute('href'))),
    ['/blog', '/blog/category/fixture']);
  await publicPage.keyboard.press('Escape');
  await drawer.waitFor({state: 'hidden'});
  assert.ok(await menu.evaluate(e => e === document.activeElement));
  if (width === 1440) {
    await menu.click();
    const panel = await drawer.locator('.navigation-drawer__panel').boundingBox();
    assert.ok(panel && panel.x + panel.width < width - 10);
    await publicPage.mouse.click(width - 10, panel.y + 50);
    await drawer.waitFor({state: 'hidden'});
    assert.equal(await menu.getAttribute('aria-expanded'), 'false');
    assert.ok(await menu.evaluate(e => e === document.activeElement));
  }
  await menu.press('Enter');
  await programs.press('Enter');
  await follow(publicPage, '#menu-programs a[href="/#programs"]', '/#programs');
  assert.equal(await publicPage.locator('#programs').count(), 1);
  await menu.press('Enter');
  await blog.press('Enter');
  await follow(publicPage, '#menu-blog a[href="/blog/category/fixture"]', '/blog/category/fixture');
  assert.equal(await publicPage.locator('#menu-blog [aria-current="page"]').getAttribute('href'), '/blog/category/fixture');
  await menu.press('Enter');
  await blog.press('Enter');
  await follow(publicPage, '#menu-blog a[href="/blog"]', '/blog');
  assert.equal(await publicPage.locator('#menu-blog [aria-current="page"]').getAttribute('href'), '/blog');
  const admin = async () => {
    await go(p, profile);
    await dim(p);
    assert.equal(await p.locator('#navigation-form').count(), 1, 'owner editor missing');
    return {
      _csrf: await p.inputValue('#navigation-form [name=_csrf]'),
      navigation_revision: await p.inputValue('#navigation-form [name=navigation_revision]')
    };
  };
  const post = async (fields, page = p) => page.evaluate(async ({url, fields}) => {
    const r = await fetch(url, {method: 'POST', body: new URLSearchParams(fields)});
    return {status: r.status, path: new URL(r.url).pathname};
  }, {url: endpoint, fields});
  const unchanged = async (fields, page = p, expected = profile) => {
    const count = writes(), before = JSON.stringify(db);
    assert.deepEqual(await post(fields, page), {status: 200, path: expected});
    assert.equal(writes(), count, 'rejected POST attempted a mutation');
    assert.ok(JSON.stringify(db) === before, 'rejected POST changed the record');
  };
  const clickAction = async action => {
    const button = action === 'save_draft' ? p.locator('#navigation-save') :
      p.locator('button[name=navigation_action][value=' + action + ']');
    if (action !== 'save_draft') {
      const confirmation = button.locator('xpath=ancestor::form').locator('input[name=confirm]');
      if (await confirmation.getAttribute('type') === 'checkbox') await confirmation.check();
    }
    const [response] = await Promise.all([
      p.waitForResponse(r => r.url() === base + endpoint && r.request().method() === 'POST'),
      p.waitForEvent('load'), button.press('Enter')
    ]);
    const sent = new URLSearchParams(response.request().postData());
    assert.equal(response.status(), 302);
    assert.equal(sent.get('navigation_action'), action);
    assert.ok(sent.get('_csrf') && sent.get('navigation_revision'));
    if (action !== 'save_draft') assert.equal(sent.get('confirm'), '1');
    await dim(p);
    return sent;
  };
  stage('anonymous gate, CSRF and draft validation');
  await go(publicPage, profile);
  assert.equal(new URL(publicPage.url()).pathname, '/login');
  const first = await admin();
  const save = {...first, navigation_action: 'save_draft', navigation_items: JSON.stringify(items)};
  await unchanged(save, publicPage, '/login');
  const noToken = {...save};
  delete noToken._csrf;
  await unchanged(noToken);
  await unchanged({...save, navigation_items: '{'});
  await unchanged({...save, navigation_items: JSON.stringify([...items, items[0]])});
  await unchanged({...save, navigation_revision: ''});
  stage('draft remains private, fresh revision required');
  assert.deepEqual(await post(save), {status: 200, path: profile});
  assert.deepEqual(state()?.draft, items);
  assert.equal(state().published, null);
  const current = await admin();
  assert.notEqual(current.navigation_revision, first.navigation_revision);
  await unchanged({...save, navigation_items: JSON.stringify(items.slice(0, 2))});
  await unchanged({...first, navigation_action: 'publish', confirm: '1'});
  for (const action of ['publish', 'discard']) await unchanged({...current, navigation_action: action});
  stage('publish rechecks dependent resources and concurrent settings edits');
  const publish = {...current, navigation_action: 'publish', confirm: '1'};
  guide.published = null;
  await unchanged(publish);
  guide.published = doc;
  practitioner.status = 'hidden';
  await unchanged(publish);
  practitioner.status = 'visible';
  db.settings.app_settings.module_blog = '0';
  await unchanged(publish);
  db.settings.app_settings.module_blog = '1';
  await go(publicPage, '/contact');
  assert.doesNotMatch(await publicPage.content(), /About the team|Service guide|Private draft title|Private hidden item/);
  stage('keyboard reorder, save, publish');
  const row = key => p.locator('#navigation-rows > li[data-key="' + key + '"]');
  await row('services').locator('[data-nav-move="-1"]').press('Enter');
  await row('about').locator('[data-nav-label]').fill('Meet the team');
  const changed = [items[1], {...items[0], label: 'Meet the team'}, ...items.slice(2)];
  const sent = await clickAction('save_draft');
  assert.deepEqual(JSON.parse(sent.get('navigation_items')), changed);
  assert.deepEqual(state().draft, changed);
  assert.equal(state().published, null);
  await clickAction('publish');
  assert.deepEqual(state().published, changed);
  assert.equal(state().draft, null);
  assert.equal(state().can_restore, true);

  const inspect = async (page, js) => {
    await go(page, '/contact');
    await dim(page);
    assert.doesNotMatch(await page.content(), /Private draft title|Private hidden item/);
    const footer = page.locator('.footer-explore .footer-links');
    assert.match(await footer.innerText(), /Meet the team/);
    assert.equal(await footer.locator('a[href="/#team"]').count(), 1);
    assert.equal(await page.locator('#primary-nav a[href="/#team"]').count(), 1);
    assert.doesNotMatch(await footer.innerText(), /Service guide/);
    const menu = page.locator('.menu-toggle');
    if (width < 744 && js) await menu.tap();
    else await menu.press('Enter');
    const nav = page.locator('#primary-nav');
    await nav.waitFor({state: 'visible'});
    const consultation = page.locator('.navigation-drawer__footer a[href="/contact#contact-form"]');
    assert.ok(await consultation.locator('svg[aria-hidden=true]').isVisible());
    if (!js) {
      assert.ok(await nav.evaluate(el => el.querySelector('.navigation-drawer__primary').clientWidth === el.clientWidth),
        'fallback navigation squeezed beside the consultation link');
    }
    const guideLink = nav.locator('a[href="/pages/guide"]');
    assert.match(await guideLink.innerText(), /Visitor guide/);
    const group = nav.locator(js ? 'button.nav-item' : '.nav-branch > summary').filter({hasText: 'Discover'});
    await group.press('Enter');
    const links = nav.locator('[id^=menu-group-] a');
    await links.first().waitFor({state: 'visible'});
    assert.deepEqual(await links.evaluateAll(nodes => nodes.map(a => a.getAttribute('href'))), ['/campaigns', '/about']);
    assert.deepEqual((await links.allTextContents()).map(t => t.trim()), ['Service guide', 'Meet the team']);
    await dim(page);
    if (js) {
      const focused = el => el.evaluate(e => document.activeElement === e);
      const back = nav.locator('.nav-back');
      assert.ok(await focused(back));
      await back.press('Enter');
      assert.ok(await focused(group));
      await group.press('Enter');
      await page.keyboard.press('Escape');
      await page.locator('#navigation-drawer').waitFor({state: 'hidden'});
      assert.ok(await focused(menu));
      assert.equal(await menu.getAttribute('aria-expanded'), 'false');
    }
  };
  stage('guest drawer and keyboard focus');
  await inspect(publicPage, true);
  stage('guest native disclosure without JavaScript');
  const fallback = await guest(false);
  await inspect(fallback, false);
  stage('header disclosures with one or both contact channels');
  const settings = db.settings.app_settings;
  db.settings.app_settings = {...settings, clinic_phones: ['+12025550101', '+12025550102'], clinic_whatsapp: []};
  await go(publicPage, '/contact');
  assert.equal(await publicPage.locator('.header-whatsapp-details').count(), 0);
  const call = publicPage.locator('.header-call-details summary');
  if (width < 744) await call.tap();
  else await call.press('Enter');
  const panel = publicPage.locator('.header-call-details .header-contact-details__links');
  const box = await panel.boundingBox();
  assert.ok(box && box.x >= 0 && box.x + box.width <= width, 'phone-only menu extends outside viewport');
  await dim(publicPage);
  await panel.locator('a').first().press('Escape');
  assert.ok(await panel.isHidden() && await call.evaluate(el => el === document.activeElement));
  db.settings.app_settings.clinic_whatsapp = ['+12025550104'];
  await go(publicPage, '/contact');
  await call.press('Enter');
  await publicPage.keyboard.press('Tab');
  assert.ok(await panel.locator('a').first().evaluate(el => el === document.activeElement));
  await panel.locator('a').last().press('Tab');
  assert.ok(await publicPage.locator('.header-whatsapp-details summary').evaluate(el => el === document.activeElement));
  assert.ok(await panel.isHidden(), 'phone menu remained open after keyboard focus left');
  await go(fallback, '/contact');
  for (const trigger of ['.header-call-details summary', '.header-whatsapp-details summary', '.menu-toggle']) {
    await fallback.locator(trigger).press('Enter');
    assert.ok(await fallback.locator(trigger).evaluate(el => el.parentElement.open));
    assert.equal(await fallback.locator('.site-header details[open]').count(), 1, 'overlapping header disclosures');
  }
  db.settings.app_settings = settings;
  await fallback.close();
  stage('unpublished page and disabled module disappear');
  guide.published = null;
  practitioner.status = 'hidden';
  db.settings.app_settings.module_campaigns = '0';
  await go(publicPage, '/contact');
  assert.equal(await publicPage.locator('#primary-nav a[href="/pages/guide"], .footer-explore a[href="/pages/guide"]').count(), 0);
  assert.equal(await publicPage.locator('#primary-nav a[href="/#team"], .footer-explore a[href="/#team"]').count(), 0);
  assert.doesNotMatch(await publicPage.content(), /Private draft title|Visitor guide|Service guide|Our practitioners/);
  practitioner.status = 'visible';
  guide.published = doc;
  db.settings.app_settings.module_campaigns = '1';
  stage('discard and restore');
  const published = await admin();
  await unchanged({...published, navigation_action: 'restore'});
  await row('about').locator('[data-nav-label]').fill('Discard this edit');
  await clickAction('save_draft');
  assert.equal(state().draft[1].label, 'Discard this edit');
  await clickAction('discard');
  assert.equal(state().draft, null);
  assert.deepEqual(state().published, changed);
  await clickAction('restore');
  assert.equal(state().published, null);
  await go(publicPage, '/contact');
  assert.doesNotMatch(await publicPage.content(), /Meet the team|Service guide|Discard this edit/);
  assert.ok(await publicPage.locator('#primary-nav a[href="/about"]').count() > 0);
  assert.equal(db.settings.app_settings.module_blog, '1');
  assert.equal(Object.keys(db.audit_events || {}).length, 6, 'one audit event per accepted action');
  stage('native Programs and Blog disclosures without scripts');
  const native = await guest(false);
  await checkMenu(native, ['/login']);
  for (const branch of ['programs', 'blog']) {
    const links = native.locator('#menu-' + branch);
    const toggle = links.locator('xpath=../summary');
    assert.ok(await links.isHidden());
    await toggle.press('Enter');
    assert.ok(await links.isVisible());
    await dim(native);
    await toggle.press('Enter');
    assert.ok(await links.isHidden());
  }
  await native.close();
  stage('owner logout and subsequent access gate');
  await checkMenu(p, ['/admin', '/logout']);
  await p.context().clearCookies({name: 'owner_fixture'});
  await follow(p, '.navigation-drawer__utility a[href="/logout"]', '/login');
  await go(p, profile);
  assert.equal(new URL(p.url()).pathname, '/login');
  await publicPage.close();
  console.log(width, 'PASS guest, owner, Programs, Blog, logout, CSRF, stale, draft, publish, visibility, keyboard, no-JS, discard, restore');
};
