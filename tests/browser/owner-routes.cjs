// Run via cashfree-settings.cjs owner-routes. The local router denies writes and external calls.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function ownerRoutesCheck({p,base,width,go,dim,db,ownerRoutes,stage}) {
  const mobile = width <= 768;
  const activate = locator => mobile ? locator.tap() : locator.click();
  const sidebar = p.locator('#admin-nav');
  const methods = [];
  // Native fragment focus can happen before hashchange handlers focus the
  // panel again. Finish that event before sending Enter to the next shortcut.
  await p.addInitScript(() => {
    window.addEventListener('hashchange', event => { window.lastShortcutURL = event.newURL; });
  });
  p.on('request', req => { if (req.method() !== 'GET') methods.push(req.method()); });
  stage('read-only owner sidebar');
  await go(p, '/admin/settings');
  const links = await sidebar.locator('a').evaluateAll(as => as.map(a=>a.getAttribute('href')).filter(h=>!h.includes('#')));
  assert.deepEqual([...links].sort(), ownerRoutes);
  let shortcuts = 0, local = 0, followed = 0;
  const pageIds = new Map(), deepLinks = [];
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
    if (destination === '/admin') {
      const metrics = p.locator('.business-metrics a');
      assert.deepEqual(await metrics.locator('span').allTextContents(), ['Confirmed bookings','Enquiries','Support tickets','Site views']);
      assert.equal(await p.locator('#agent-insights,.agent-diagnostics,#agent-guide').count(), 0);
      assert.ok(await p.locator('#follow-up').isVisible());
      assert.equal(await p.locator('.business-period [aria-current]').innerText(), '7 days');
    }
    if (destination === '/admin/agent-activity') {
      assert.ok(await p.locator('#agent-insights').isVisible());
      assert.equal(await p.locator('#agent-form').count(),0);
    }
    pageIds.set(destination, await p.locator('[id]').evaluateAll(nodes => nodes.map(node => node.id)));
    const targets = await p.locator('.admin-shortcuts a').evaluateAll(as=>as.map(a=>a.getAttribute('href')));
    for (const target of targets) {
      stage(destination+' shortcut '+target);
      shortcuts++;
      if (!target.startsWith('#')) {
        const [path, fragment] = target.split('#');
        assert.ok(ownerRoutes.includes(path) || path === '/blog',target);
        if (fragment) deepLinks.push([path, fragment]);
        // Exercise cross-page links on desktop. Phone checks also resolve each fragment in its rendered destination.
        if (!mobile) {
          const [next] = await Promise.all([
            p.waitForResponse(r => r.request().isNavigationRequest() && r.url() === base + path),
            p.locator('.admin-shortcuts a[href="'+target+'"]').press('Enter')
          ]);
          assert.equal(next.status(), 200, target);
          await p.waitForURL(base + target);
          if (fragment) await p.locator('#'+fragment).waitFor({state:'visible'});
          await go(p,destination);
          followed++;
        }
        continue;
      }
      const section = p.locator(target);
      assert.equal(await section.count(),1,target);
      await p.locator('.admin-shortcuts a[href="'+target+'"]').press('Enter');
      await p.waitForURL(base+destination+target);
      await p.waitForFunction(url => window.lastShortcutURL === url, base+destination+target, {timeout:2500});
      await p.waitForFunction(id=>document.activeElement===document.getElementById(id),target.slice(1),{timeout:2500});
      local++;
    }
  }
  for (const [path, id] of deepLinks) {
    assert.equal(pageIds.get(path).filter(value => value === id).length, 1, path+'#'+id);
  }
  assert.ok(deepLinks.length > 0);
  if (!mobile) assert.equal(followed, shortcuts-local);
  console.log(width,deepLinks.length,'cross-page fragments resolved,',followed,'cross-page shortcuts followed');
  assert.ok(local > 0 && shortcuts > local, 'expected both local and cross-page shortcuts');
  stage('business dashboard and reporting period');
  const now = Math.floor(Date.now()/1000)-5;
  const key = require('node:crypto').createHash('sha256').update('campaign:example').digest('hex').slice(0,24);
  const bucket = (age,views,clicks) => ({
    id:new Date((now-age*86400)*1000).toISOString().slice(0,10).replaceAll('-','')+'-'+key,views,clicks
  });
  db.page_metrics = {today:bucket(0,12,3),earlier:bucket(15,20,1)};
  db.campaign_pages = {example:{id:'example',slug:'coaching',title:'Group coaching',status:'published'}};
  const booking = {booking_owner:'owner-fixture',confirmed_at:now,created_at:now,start:now+86400};
  db.appointments = {
    visit:{...booking,id:'visit',status:'confirmed'}, hold:{...booking,id:'hold',status:'held'},
    review:{...booking,id:'review',status:'payment_review'}
  };
  db.contact_submissions = {
    latest:{id:'latest',created_at:now,status:'new',campaign_id:'example'},
    earlier:{id:'earlier',created_at:now-15*86400,status:'read'}
  };
  db.support_tickets = {
    open:{id:'a'.repeat(16),created_at:now,status:'open',message:'Private ticket fixture',context:'support chat'},
    closed:{id:'b'.repeat(16),created_at:now,status:'closed',message:'Private ticket fixture'},
    invalid:{id:'irrelevant',created_at:now,status:'open',message:''}
  };
  await go(p,'/admin');
  assert.deepEqual(await p.locator('.business-metrics strong').allTextContents(),['1','1','2','12']);
  assert.equal(await p.locator('.campaign-stats a').getAttribute('href'),'/campaigns/coaching');
  assert.deepEqual(await p.locator('.campaign-stats div:last-child span').evaluateAll(els=>els.map(el=>el.lastChild.textContent)),['12','3','1']);
  assert.equal(await p.locator('.traffic-chart svg').count(),7);
  assert.deepEqual(await p.locator('.business-panel > .business-row strong').allTextContents(),['1','1','1','1','0']);
  assert.doesNotMatch(await p.locator('.admin-body').innerText(),/Private ticket fixture|Agent health|P95/);
  await activate(p.locator('.business-period a[href="/admin?days=30"]'));
  await p.waitForURL(base+'/admin?days=30');
  assert.equal(await p.locator('.business-period [aria-current]').innerText(), '30 days');
  assert.deepEqual(await p.locator('.business-metrics strong').allTextContents(),['1','2','2','32']);
  assert.equal(await p.locator('.traffic-chart svg').count(),30);
  assert.deepEqual(await p.locator('.campaign-stats div:last-child span').evaluateAll(els=>els.map(el=>el.lastChild.textContent)),['32','4','1']);
  await dim(p);
  assert.deepEqual(methods,[],'unexpected mutation');
  console.log(width,'PASS', links.length,'owner page clicks,',shortcuts,'shortcut destinations,',local,'fragment focus checks');
};
