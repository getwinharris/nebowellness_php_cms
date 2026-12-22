// Full admin shell, synthetic inventory and intercepted requests only.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {existsSync} = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname,'../..');
const origin = 'https://media.test';
const art = require('../fixtures/browser-art.cjs');
const items = [
    ...['png','webp'].map(ext => ({
        id:'art-' + ext, bundled:true, selectable:true, in_use:ext === 'png',
        url:'/assets/images/media/2026/06/shared-art.' + ext
    })),
    {id:'cover', managed:true, selectable:true, context:'consultants', description:'Workshop cover',
        url:'/assets/images/logo-192.png', original_name:'cover.png'},
    {id:'protected', managed:true, selectable:false, in_use:true, url:'/assets/images/bapXfavicon.png',
        used_in:[{type:'cms_pages',name:'Contact us'}]},
    {id:'legacy', selectable:false, url:'https://outside.test/untrusted.png'}
];
function render(archived, rows) {
    const php = String.raw`
        $_SERVER['REQUEST_URI']='/admin/media';
        $_SERVER['REQUEST_METHOD']='GET';
        $_SERVER['HTTP_HOST']='media.test';
        require 'app/bootstrap.php';
        $_SESSION['user']=['role'=>'admin','email'=>'owner@example.test'];
        $_SESSION['csrf_token']='fixture';
        (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,['id'=>'app_settings']);
        $items=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        $archived=(bool)$argv[1];
        $pageTitle='Media Library';
        $viewFile=app_path('views/admin/media.php');
        require app_path('views/layouts/admin.php');`;
    return execFileSync('php',['-r',php,String(+archived)],{
        cwd:root,input:JSON.stringify(rows),env:{
            PATH:process.env.PATH,BAPX_TEST_MODE:'1',APP_URL:origin,
            BAPX_REMOTE_DB_URL:'http://127.0.0.1:1/remotedb',BAPX_MYSQL_HOST:'127.0.0.1',BAPX_MYSQL_PORT:'1'
        }
    });
}

async function run(browser,width,javaScriptEnabled) {
    const page = await browser.newPage({
        viewport:{width,height:844}, javaScriptEnabled, hasTouch:width < 744,
        permissions:['clipboard-write','clipboard-read'], serviceWorkers:'block', reducedMotion:'reduce'
    });
    page.setDefaultTimeout(5000);
    const errors = [], posts = [];
    page.on('pageerror', error => errors.push(error.message));
    let archived = false;
    await page.route('**/*',route => {
        const request = route.request(), url = new URL(request.url());
        if (url.origin !== origin) {
            if (url.host === 'outside.test') errors.push('External image request');
            return route.abort();
        }
        if (request.method() === 'POST' && url.pathname === '/admin/media/archive') {
            const fields = new URLSearchParams(request.postData());
            posts.push([fields.get('action'),fields.getAll('media_ids[]'),fields.get('confirm_change'),fields.get('_csrf')]);
            archived = fields.get('action') === 'archive';
            return route.fulfill({contentType:'text/html',body:render(archived,archived ? items.slice(0,2) : items)});
        }
        if (request.method() !== 'GET') {
            errors.push('Unexpected write');
            return route.abort();
        }
        if (url.pathname === '/admin/media') return route.fulfill({contentType:'text/html',body:render(false,items)});
        if (items.some(item => item.url === url.pathname)) {
            const format = url.pathname.endsWith('.webp') ? 'webp' : 'png';
            return route.fulfill({contentType:'image/' + format, body:art[format]});
        }
        const file = path.join(root,url.pathname);
        return url.pathname.startsWith('/assets/') && existsSync(file) ? route.fulfill({path:file}) : route.abort();
    });
    await page.goto(origin + '/admin/media');
    const tile = page.locator('.media-library .admin-media-tile');
    const first = tile.first(), preview = first.locator('[data-media-preview]');
    const check = page.locator('[data-media-choice]');
    const confirm = page.locator('[name=confirm_change]');
    const submit = page.locator('[data-media-selection] button[type=submit]');
    const search = page.getByRole('searchbox',{name:'Search images'});
    const noOverflow = async () => assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
    await noOverflow();
    assert.equal(await page.locator('[data-media-url]:visible').count(),0);
    assert.equal(await tile.last().locator('a,img').count(),0);
    assert.equal(await check.nth(3).getAttribute('name'),null);
    assert.equal(await preview.getAttribute('target'),'_blank');
    if (!javaScriptEnabled) {
        assert.ok(await check.nth(3).isDisabled());
        assert.ok(await search.isHidden());
        assert.ok(await first.locator('[data-copy-one]').isHidden());
        assert.equal(await page.getByText('View archive').getAttribute('href'),'/admin/media?view=archive');
    } else {
        const geometry = await first.evaluate(el=>({top:el.getBoundingClientRect().top,width:el.getBoundingClientRect().width}));
        assert.ok(geometry.top < 800 && geometry.width >= 220, JSON.stringify(geometry));
        await page.getByText('Upload images',{exact:true}).click();
        await page.locator('input[type=file]').setInputFiles({name:'fixture.png',mimeType:'image/png',buffer:art.png});
        await noOverflow();
        await page.getByText('Upload images',{exact:true}).click();
        await search.fill('workshop');
        await search.press('Enter');
        assert.equal(await tile.locator('h3:visible').innerText(),'cover.png');
        await check.nth(2).check();
        await confirm.check();
        await search.fill('not-a-match');
        assert.ok(await page.locator('[data-media-empty]').isVisible());
        assert.ok(!await check.nth(2).isChecked() && !await confirm.isChecked() && await submit.isDisabled());
        await page.getByText('Reset filters').click();
        assert.ok(await search.evaluate(el=>el === document.activeElement));
        await page.locator('[data-media-source]').selectOption('upload');
        assert.equal(await page.locator('.admin-media-tile:visible').count(),2);
        const protectedTile = tile.nth(3);
        await protectedTile.locator('summary').click();
        assert.equal(await protectedTile.getByText('Contact us').getAttribute('href'),'/admin/pages');
        assert.match(await protectedTile.innerText(),/Protected · In use/);
        await page.getByText('Reset filters').click();
        await page.locator('[data-media-folder]').selectOption({label:'Media'});
        assert.equal(await page.locator('.admin-media-tile:visible').count(),2);
        if (width < 744) await preview.tap();
        else await preview.press('Enter');
        const dialog = page.getByRole('dialog',{name:'shared-art.png'});
        assert.ok(await dialog.isVisible());
        assert.equal(await dialog.locator('a').getAttribute('href'),origin + items[0].url);
        await dialog.locator('img').evaluate(img=>img.decode());
        await page.keyboard.press('Escape');
        assert.ok(await dialog.isHidden());
        assert.ok(await preview.evaluate(el=>el === document.activeElement));
        await first.locator('[data-copy-one]').click();
        assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),origin + items[0].url);
        await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{value:undefined,configurable:true}));
        await first.locator('[data-copy-one]').click();
        assert.equal(await page.locator('[data-copy-fallback] textarea').inputValue(),origin + items[0].url);
        await check.first().check();
        await page.locator('[data-clear-selection]').click();
        assert.equal(await page.locator('[data-media-choice]:checked').count(),0);
    }
    for (const action of ['archive','restore']) {
        await check.first().check();
        await confirm.check();
        if (width < 744) await tile.nth(1).locator('.media-choice').tap();
        else await check.nth(1).press('Space');
        if (javaScriptEnabled) {
            assert.match(await page.locator('[data-selection-count]').innerText(),/2 selected/);
            assert.ok(!await confirm.isChecked() && await submit.isDisabled());
            await confirm.check();
        }
        await noOverflow();
        assert.equal(await submit.innerText(),action === 'archive' ? 'Remove from library' : 'Restore');
        await Promise.all([page.waitForNavigation(),submit.click()]);
        assert.deepEqual(posts.at(-1),[action,['art-png','art-webp'],'1','fixture']);
        assert.equal(await tile.count(),action === 'archive' ? 2 : items.length);
    }
    assert.equal(posts.length,2);
    assert.deepEqual(errors,[]);
    console.log('Media filters, preview and reversible selection',width,javaScriptEnabled ? 'enhanced' : 'native');
    await page.close();
}

(async()=>{
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const width of [1440,375,390,743,744]) await run(browser,width,true);
        await run(browser,375,false);
    } finally {
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exitCode=1});
