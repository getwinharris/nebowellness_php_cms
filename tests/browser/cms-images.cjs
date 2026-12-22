// Render the real owner template. All media and requests stay inside this fixture.
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),origin='https://cms-fixture.test';
async function check(browser,width,mode,javaScriptEnabled=true){
    const html=execFileSync('php',['tests/fixtures/cms-page-view.php','/admin/pages',mode],{
        cwd:root,env:{PATH:process.env.PATH,BAPX_TEST_MODE:'1',APP_URL:origin},encoding:'utf8',stdio:['ignore','pipe','pipe']
    });
    const page=await browser.newPage({viewport:{width,height:844},hasTouch:width<=480,javaScriptEnabled,serviceWorkers:'block'});
    const errors=[];let writes=0;
    page.setDefaultTimeout(6000);
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',r=>{
        const u=new URL(r.request().url());
        if(r.request().method()!=='GET'){writes++;return r.abort()}
        if(u.origin!==origin)return r.abort();
        if(u.pathname==='/admin/pages')return r.fulfill({contentType:'text/html',body:html});
        if (/^\/assets\/images\/blog\/(?:test-\d+|fixture-cover)\.webp$/.test(u.pathname)) {
            return r.fulfill({contentType:'image/webp',body:require('../fixtures/browser-art.cjs').webp});
        }
        const f=path.join(root,u.pathname);
        if(f.startsWith(root+'/assets/')&&fs.existsSync(f)&&fs.statSync(f).isFile())return r.fulfill({path:f});
        return r.fulfill({status:404,body:''});
    });
    try{
        await page.goto(origin+'/admin/pages');
        const activate=locator=>width<=480?locator.tap():locator.press('Enter');
        const fields=page.locator('[data-page-image]'),choose=page.locator('[data-image-choose]');
        assert.equal(await fields.count(),2);
        const source='/assets/images/blog/fixture-cover.webp';
        await page.locator('.cms-create summary').click();
        await page.locator('.cms-new [name=title]').fill('Visit the café');
        const slug=page.locator('.cms-new [name=slug]');
        assert.equal(await slug.inputValue(),javaScriptEnabled?'visit-the-cafe':'');
        await slug.fill('my-guide');await page.locator('.cms-new [name=title]').fill('Another title');
        assert.equal(await slug.inputValue(),'my-guide');
        if(mode==='gallery'&&javaScriptEnabled){
            const modal=page.getByRole('dialog',{name:'Choose an image'});
            await activate(choose.last());
            const search=modal.getByRole('searchbox');
            await search.waitFor();
            assert.ok(await search.evaluate(e=>e===document.activeElement));
            const tiles=modal.locator('.cms-image-grid button');
            assert.equal(await tiles.count(),12);
            await activate(modal.getByText('Show more images'));
            assert.ok(await tiles.count()>12);
            assert.ok(await modal.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
            await search.fill('no matches here');assert.equal(await tiles.count(),0);
            await search.fill('fixture-cover');assert.equal(await tiles.count(),1);
            await tiles.first().locator('img').evaluate(e=>e.decode());
            if(process.env.CMS_CAPTURE)await page.screenshot({path:path.join(process.env.CMS_CAPTURE,'picker-'+width+'.png')});
            await activate(tiles.first());await modal.waitFor({state:'hidden'});
            assert.equal(await fields.first().inputValue(),'');
            assert.equal(await fields.last().inputValue(),source);
            assert.equal(await page.locator('input[name$="[image_alt]"]').last().inputValue(),'Second description');
            assert.equal(await page.locator('.cms-image-tools img').last().getAttribute('src'),source);
            await activate(choose.last());
            assert.equal(await modal.locator('[aria-pressed=true]').count(),1);
            await page.keyboard.press('Escape');
            assert.ok(await choose.last().evaluate(e=>e===document.activeElement));
            await activate(choose.first());await activate(modal.getByText('Cancel'));
            assert.equal(await fields.first().inputValue(),'');
            const sent=await fields.last().evaluate(e=>{const fd=new FormData(e.form);return [fd.get(e.name),fd.get('revision').length]});
            assert.deepEqual(sent,[source,64]);
        } else {
            assert.equal(await page.locator('[data-image-choose]:visible').count(),0);
            await fields.first().fill(source);assert.equal(await fields.first().inputValue(),source);
            if(mode==='gallery')assert.ok(await page.locator('#cms-images option').count()>12);
            else assert.match(await page.locator('.cms-image-field small').first().innerText(),mode==='offline'?/could not load/:/No available images/);
        }
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
        assert.deepEqual(errors,[]);assert.equal(writes,0);console.log('PASS',width,mode,javaScriptEnabled);
    }finally{await page.close()}
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try{
        for(const width of [375,390,480,481,900,901,1440])await check(browser,width,'gallery');
        await check(browser,375,'gallery',false);await check(browser,390,'empty');await check(browser,1440,'offline');
    }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
