const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
function render(archived,eligible) {
    const php=`
        require 'app/bootstrap.php';
        $csrf='fixture';$archived=(bool)$argv[1];
        $items=$archived?[]:[['url'=>'/assets/protected.jpg','managed'=>true,'selectable'=>false,'in_use'=>true]];
        if($argv[2])$items[]=['id'=>'fixture-upload','url'=>'/assets/upload.jpg','managed'=>true,'selectable'=>true,'in_use'=>false];
        echo '<!doctype html><link rel="stylesheet" href="/assets/css/band.css">';
        require app_path('views/admin/media.php');`;
    return execFileSync('php',['-r',php,String(+archived),String(+eligible)],{cwd:root,env:{...process.env,BAPX_TEST_MODE:'1'}});
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try {
        for (const width of [1440,375,390]) {
            const page=await browser.newPage({viewport:{width,height:844},permissions:['clipboard-read','clipboard-write']});
            let archived=false,eligible=false;
            const posted=[];
            await page.route('https://media.test/**',route=>{
                const request=route.request(), url=new URL(request.url());
                if(url.pathname==='/admin/media/archive'){
                    const fields=new URLSearchParams(request.postData());
                    posted.push([fields.get('action'),fields.getAll('media_ids[]'),fields.get('confirm_change')]);
                    archived=fields.get('action')==='archive';
                    return route.fulfill({contentType:'text/html',body:render(archived,eligible)});
                }
                if(url.pathname==='/admin/media')return route.fulfill({contentType:'text/html',body:render(archived,eligible)});
                if(['/assets/css/band.css','/assets/media-selection.js'].includes(url.pathname))return route.fulfill({path:path.join(root,url.pathname)});
                return route.abort();
            });
            await page.goto('https://media.test/admin/media');
            const form=page.locator('[data-media-selection]');
            const select=form.locator('[data-media-choice]');
            const submit=form.locator('button[type=submit]');
            const confirm=form.locator('input[name=confirm_change]');
            await select.check();
            await form.locator('[data-copy-images]').click();
            assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),'https://media.test/assets/protected.jpg');
            assert.ok(await submit.isDisabled());
            assert.equal(await form.evaluate(f=>new FormData(f).has('media_ids[]')),false);
            eligible=true;
            await page.reload();
            await select.last().check();
            await confirm.check();
            await select.first().check();
            assert.ok(!await confirm.isChecked() && await submit.isDisabled());
            await page.locator('[data-upload-filter] input').check();
            assert.equal(await form.locator('.admin-media-tile:visible').count(),1);
            assert.ok(await submit.isDisabled());
            for (const action of ['archive','restore']) {
                if(action==='restore')await select.check();
                await confirm.check();
                await Promise.all([page.waitForNavigation(),submit.click()]);
                assert.deepEqual(posted.at(-1),[action,['fixture-upload'],'1']);
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
            }
            console.log('Protected copy, confirmed archive and restore form submissions passed',width);
            await page.close();
        }
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
