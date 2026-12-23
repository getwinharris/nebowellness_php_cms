// Run via cashfree-settings.cjs owner-routes. The local router denies writes and external calls.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function ownerRoutesCheck({p,base,width,go,dim,ownerRoutes,stage}) {
  const mobile = width <= 768;
  const activate = locator => mobile ? locator.tap() : locator.click();
  const sidebar = p.locator('#admin-nav');
  const methods = [];
  p.on('request', req => { if (req.method() !== 'GET') methods.push(req.method()); });
  stage('read-only owner sidebar');
  await go(p, '/admin/settings');
  const links = await sidebar.locator('a').evaluateAll(as => as.map(a=>a.getAttribute('href')).filter(h=>!h.includes('#')));
  assert.deepEqual([...links].sort(), ownerRoutes);
  let shortcuts = 0, local = 0;
  for (const destination of links) {
    stage('follow '+destination);
    if (mobile) await activate(p.locator('#sidebarToggle'));
    const selector = 'a[href="'+destination+'"]';
    const link = sidebar.locator(selector);
    if (!await link.isVisible()) {
      await activate(sidebar.locator('details').filter({has:p.locator(selector)}).locator('summary'));
    }
    const [response] = await Promise.all([
      p.waitForResponse(r => r.request().isNavigationRequest() && r.url() === base + destination),
      activate(link)
    ]);
    assert.equal(response.status(),200,destination);
    await p.waitForURL(base+destination);
    await p.waitForLoadState('load');
    assert.match(response.headers()['cache-control'],/no-store/);
    const current = sidebar.locator('[aria-current=page]');
    assert.equal(await current.count(),1,destination);
    assert.equal(await current.getAttribute('href'),destination);
    assert.ok(await p.locator('.admin-topbar h1').isVisible(),destination);
    assert.ok((await p.locator('.admin-topbar h1').innerText()).trim(),destination);
    assert.ok((await p.locator('.admin-body').innerText()).trim(),destination);
    await dim(p);
    const targets = await p.locator('.admin-shortcuts a').evaluateAll(as=>as.map(a=>a.getAttribute('href')));
    for (const target of targets) {
      stage(destination+' shortcut '+target);
      shortcuts++;
      if (!target.startsWith('#')) {
        assert.ok(ownerRoutes.includes(target.split('#')[0]) || target==='/blog',target);
        continue;
      }
      const section = p.locator(target);
      assert.equal(await section.count(),1,target);
      await p.locator('.admin-shortcuts a[href="'+target+'"]').press('Enter');
      await p.waitForURL(base+destination+target);
      await p.waitForFunction(id=>document.activeElement===document.getElementById(id),target.slice(1),{timeout:2500});
      local++;
    }
  }
  assert.ok(local > 0 && shortcuts > local, 'expected both local and cross-page shortcuts');
  assert.deepEqual(methods,[],'unexpected mutation');
  console.log(width,'PASS', links.length,'owner page clicks,',shortcuts,'shortcut destinations,',local,'fragment focus checks');
};
