const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const {test} = require('node:test');
const {copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, symlinkSync, writeFileSync} = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const tenant = 'https://studio.example.test';
const reference = 'https://www.nebowellness.com';

function fixture(t) {
    const tmp = mkdtempSync(path.join(os.tmpdir(), 'blog-cli-'));
    t.after(() => rmSync(tmp, {recursive: true, force: true}));
    const cwd = path.join(tmp, 'app');
    for (const file of ['bapXcms', 'cli/bapXcms', 'cli/blog-read.php', 'cli/doc-read.php',
        'cli/blog-write.php', 'cli/doc-write.php', 'config/database.php', 'app/bootstrap.php',
        ...['EnvService', 'BlogService', 'BlogRevisionStore', 'SiteProfileService', 'MarkdownRenderer'].map(name => 'app/Services/' + name + '.php')]) {
        mkdirSync(path.dirname(path.join(cwd, file)), {recursive: true});
        copyFileSync(path.join(root, file), path.join(cwd, file));
    }
    const site = path.join(cwd, 'content/site/blog/posts');
    const bundled = path.join(cwd, 'content/blog/posts');
    for (const dir of [site, bundled]) mkdirSync(dir, {recursive: true});
    function run(url, args, lines = [], code = 0) {
        // No inherited application configuration, real records or provider requests.
        const env = {PATH:process.env.PATH, HOME:tmp, TMPDIR:tmp, BAPX_TEST_MODE:'1'};
        if (url) env.APP_URL = url;
        const result = spawnSync('./bapXcms', args, {cwd, env, encoding:'utf8', input:lines.join('\n') + '\n', timeout:10000});
        assert.equal(result.status, code, args.join(' ') + ' ' + (result.error || result.stderr));
        if (code !== 0) assert.equal(result.stdout, '');
        else assert.equal(result.stderr, '');
        return code ? result.stderr : result.stdout;
    }
    return {cwd, site, bundled, run};
}

test('CLI readers and writers use the same installation, including identical slugs and draft guides', t => {
    const {cwd, site, bundled, run} = fixture(t);
    for (const [url, name] of [[reference, 'Reference'], [tenant, 'Studio']]) {
        run(url, ['write', 'blog'], [name + ' article', 'shared', 'news', 'Editor', '2025-01-01', '', 'n', name + ' text', 'category: help', '.']);
        run(url, ['write', 'doc'], [name + ' guide', 'guide', 'Summary', name + ' instructions', '.']);
        run(url, ['write', 'docs'], [name + ' other', name.toLowerCase(), 'Summary', 'Other guide', '.']);
    }
    for (const [url, name, dir, other] of [
        [reference, 'Reference', bundled, 'Studio'], ['https://nebowellness.com', 'Reference', bundled, 'Studio'],
        [tenant, 'Studio', site, 'Reference'], ['https://nebowellness.com.example.test', 'Studio', site, 'Reference'],
        ['', 'Studio', site, 'Reference'],
    ]) {
        const listing = run(url, ['read', 'blog']);
        assert.ok(listing.includes(name + ' article') && listing.includes(name + ' guide'));
        assert.ok(!listing.includes(other));
        const article = run(url, ['read', 'blog', 'shared']);
        assert.ok(article.includes(name + ' text') && !article.includes(other));
        assert.match(article, /Published:\s+false/);
        for (const command of ['doc', 'docs']) {
            const guides = run(url, ['read', command]);
            assert.ok(guides.includes(name + ' guide') && guides.includes(name + ' other'));
            assert.doesNotMatch(guides, /article/);
            assert.equal(run(url, ['read', command, 'guide']), readFileSync(path.join(dir, 'guide.md'), 'utf8'));
            assert.match(run(url, ['read', command, 'shared'], [], 1), /Customer guide not found/);
            assert.match(run(url, ['read', command, other.toLowerCase()], [], 1), /Customer guide not found/);
        }
        assert.match(run(url, ['read', 'blog', other.toLowerCase()], [], 1), /Blog post not found/);
    }
    writeFileSync(path.join(cwd, '.env'), 'APP_URL=' + reference + '\n');
    assert.match(run('', ['read', 'blog', 'shared']), /Reference article/);
    assert.match(run(tenant, ['read', 'blog', 'shared']), /Studio article/);
    assert.match(run(tenant, ['write', 'docs', 'shared'], [], 1), /Customer guide not found/);
    assert.match(run(tenant, ['read', 'blog', 'shared']), /Studio article/);
});

test('empty, missing and linked installation content never falls back to bundled articles', t => {
    const {site, bundled, run} = fixture(t);
    run(reference, ['write', 'docs'], ['Bundled guide', 'only-here', '', 'Reference body', '.']);
    assert.match(run(tenant, ['read', 'blog']), /No blog posts/);
    assert.match(run(tenant, ['read', 'doc']), /No customer guides/);
    for (const kind of ['blog', 'docs']) {
        assert.match(run(tenant, ['read', kind, 'only-here'], [], 1), /not found/);
        assert.match(run(tenant, ['read', kind, '../only-here'], [], 1), /Invalid article slug/);
    }
    symlinkSync(path.join(bundled, 'only-here.md'), path.join(site, 'only-here.md'));
    assert.match(run(tenant, ['read', 'blog', 'only-here'], [], 1), /not found/);
    assert.match(run(tenant, ['read', 'doc']), /No customer guides/);
    rmSync(site, {recursive:true});
    for (const kind of ['blog', 'doc']) {
        assert.match(run(tenant, ['read', kind], [], 1), /Article storage unavailable/);
        assert.match(run(tenant, ['read', kind, 'only-here'], [], 1), /Article storage unavailable/);
    }
    symlinkSync(bundled, site, 'dir');
    assert.match(run(tenant, ['read', 'docs'], [], 1), /Article storage unavailable/);
});
