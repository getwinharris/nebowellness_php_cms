'use strict';

const assert = require('node:assert/strict');
const {test} = require('node:test');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const url = '/assets/images/media/uploads/2026/12/sample-1a2b3c4d.png';
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64');

// Every call uses a new process. No bootstrap, host configuration or database.
function media(app, key, source = null) {
    const script = String.raw`
        require 'app/Services/ManagedMediaStore.php';
        [$app, $key, $source] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $store = new App\Services\ManagedMediaStore($app);
        if ($source !== null) {
            try { $store->save($key, $source); }
            catch (RuntimeException|InvalidArgumentException|DomainException $error) {
                echo 'false';
                exit;
            }
        }
        echo json_encode($store->resolve($key), JSON_THROW_ON_ERROR);
    `;
    return JSON.parse(execFileSync('php', ['-r', script], {
        cwd: root, env: {PATH: process.env.PATH}, input: JSON.stringify([app, key, source]), encoding: 'utf8',
    }));
}

function installation(t) {
    const parent = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'managed-media-')));
    t.after(() => fs.rmSync(parent, {recursive: true, force: true}));
    const app = path.join(parent, 'public_html');
    const source = path.join(app, url);
    fs.mkdirSync(path.dirname(source), {recursive: true});
    fs.writeFileSync(source, png);
    return {parent, app, source};
}

test('an upload survives checkout replacement and is scoped to its installation', t => {
    const {parent, app, source} = installation(t);
    const saved = media(app, url, source);
    assert.ok(saved && saved.startsWith(parent + path.sep) && !saved.startsWith(app + path.sep));
    fs.rmSync(app, {recursive: true});
    fs.mkdirSync(app);
    assert.equal(media(app, url), saved);
    assert.deepEqual(fs.readFileSync(saved), png);
    fs.mkdirSync(path.join(app, 'app/Services'), {recursive:true});
    for (const file of ['index.php', 'app/Services/ManagedMediaStore.php']) {
        fs.copyFileSync(path.join(root, file), path.join(app, file));
    }
    for (const method of ['GET','HEAD']) {
        const body = execFileSync('php', ['-r',
            '$_SERVER["REQUEST_URI"]=$argv[1]; $_SERVER["REQUEST_METHOD"]=$argv[2]; require "index.php";',
            url + '?v=1', method], {cwd:app,env:{PATH:process.env.PATH}});
        assert.deepEqual(body, method === 'GET' ? png : Buffer.alloc(0));
    }
    const campaign = execFileSync('php', ['-r',String.raw`
        require 'app/Services/ManagedMediaStore.php';
        require 'app/Services/CampaignPageService.php';
        function app_path($file='') { global $argv; return $argv[1].'/'.$file; }
        echo App\Services\CampaignPageService::editorialImage(['image_url'=>$argv[2]]);
    `,app,url], {cwd:root, env:{PATH:process.env.PATH},encoding:'utf8'});
    assert.equal(campaign,url);
    const other = path.join(parent, 'other-site');
    fs.mkdirSync(other);
    assert.equal(media(other, url), null);
});

test('invalid upload keys and non-image bytes cannot become public', t => {
    const {app, source} = installation(t);
    for (const key of [url.replace('/12/', '/13/'), url.replace('sample-', '../sample-'),
        url.replace('sample-', '%2e%2e%2fsample-'), url.replace('uploads/', ''), url + '.php',
        url.replace('.png', '.jpg'), url.replace('-1a2b3c4d', '')]) {
        assert.equal(media(app, key, source), false, key);
        assert.equal(media(app, key), null, key);
    }
    fs.writeFileSync(source, '<html>not a raster image</html>');
    assert.equal(media(app, url, source), false);
    assert.equal(media(app, url), null);
});

test('managed URLs cannot be overwritten or redirected through symlinks', t => {
    const {parent, app, source} = installation(t);
    const saved = media(app, url, source);
    assert.ok(saved);
    fs.writeFileSync(source, Buffer.concat([png, Buffer.from('replacement')]));
    assert.equal(media(app, url, source), false);
    assert.deepEqual(fs.readFileSync(saved), png);
    const outside = path.join(parent, 'outside.png');
    fs.writeFileSync(outside, png);
    fs.unlinkSync(saved);
    fs.symlinkSync(outside, saved);
    assert.equal(media(app, url), null);
    assert.equal(media(app, url, source), false);
    assert.deepEqual(fs.readFileSync(outside), png);
    fs.unlinkSync(saved);
    fs.unlinkSync(source);
    fs.symlinkSync(outside, source);
    assert.equal(media(app, url, source), false);
    assert.equal(media(app, url), null);
});

test('a linked or inaccessible storage directory cannot receive uploads', t => {
    const {app, source, parent} = installation(t);
    const directory = path.dirname(media(app, url, source));
    fs.renameSync(directory, path.join(parent, 'backup'));
    fs.symlinkSync(path.join(parent, 'backup'), directory);
    assert.equal(media(app, url), null);
    assert.equal(media(app, url.replace('sample-', 'other-'), source), false);
    fs.unlinkSync(directory);
    fs.writeFileSync(directory, 'unavailable');
    assert.equal(media(app, url, source), false);
    assert.equal(fs.readFileSync(directory, 'utf8'), 'unavailable');
});
