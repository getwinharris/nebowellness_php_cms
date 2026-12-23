// Shared by the isolated owner and customer journeys. Both start in reduced motion.
'use strict';
const assert = require('node:assert/strict');

module.exports = async function pointerFeedback(page, link, touch) {
    const active = page.locator('.site-pointer.is-moving');
    const size = () => page.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.scrollHeight]);
    const before = await size();
    await link.hover();
    assert.equal(await active.count(), 0);
    await page.emulateMedia({reducedMotion:'no-preference'});
    if (touch) {
        await link.dispatchEvent('pointermove', {pointerType:'touch', isPrimary:true});
        assert.equal(await active.count(), 0);
    } else {
        await page.mouse.move(15, 15);
        await link.hover();
        await page.locator('.site-pointer.is-moving.is-action').waitFor({state:'attached'});
        assert.equal(await active.getAttribute('aria-hidden'), 'true');
        assert.equal(await active.evaluate(el => getComputedStyle(el).pointerEvents), 'none');
        assert.ok(await link.evaluate(el => {
            const r = el.getBoundingClientRect();
            return el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
        }));
        assert.deepEqual(await size(), before);
        await page.keyboard.press('Shift');
        await active.waitFor({state:'detached'});
        await page.mouse.move(20, 20);
        await link.hover();
        await active.waitFor({state:'attached'});
        await page.emulateMedia({forcedColors:'active'});
        await active.waitFor({state:'detached'});
    }
    await page.emulateMedia({reducedMotion:'reduce',forcedColors:'none'});
    assert.equal(await active.count(), 0);
};
