const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync, spawnSync } = require('node:child_process');
const { copyFileSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } = require('node:fs');
const os = require('node:os');
const path = require('node:path');

function isolatedSource(t) {
    const dir = mkdtempSync(path.join(os.tmpdir(), 'bapxcms-source-'));
    t.after(() => rmSync(dir, { recursive: true, force: true }));
    mkdirSync(path.join(dir, 'cli'));
    for (const file of ['.gitattributes', '.gitignore', '.env.example', 'cli/bapXcms']) {
        copyFileSync(path.resolve(__dirname, '..', file), path.join(dir, file));
    }
    return dir;
}

test('CLI requires an installation target and never contacts a default tenant', t => {
    const cwd = isolatedSource(t);
    const run = (args, env = {}) => spawnSync('bash', ['cli/bapXcms', 'db', ...args], {
        cwd, encoding: 'utf8', env: { PATH: process.env.PATH, ...env },
    });
    assert.match(run(['help']).stdout, /Remote endpoint: unconfigured/);
    const noTarget = run(['status']);
    assert.notEqual(noTarget.status, 0);
    assert.match(noTarget.stderr, /Configure APP_URL or BAPX_REMOTE_DB_URL/);
    const app = { APP_URL: 'https://tenant.example.test/' };
    assert.match(run(['help'], app).stdout, /https:\/\/tenant\.example\.test\/remotedb/);
    assert.match(run(['status'], app).stderr, /Configure BAPX_MYSQL_PASS/);
    const override = { ...app, BAPX_REMOTE_DB_URL: 'https://isolated.example.test/remotedb' };
    assert.match(run(['help'], override).stdout, /https:\/\/isolated\.example\.test\/remotedb/);
});

test('source archives keep the example and exclude private installation files even when tracked', t => {
    const cwd = isolatedSource(t);
    const git = (...args) => execFileSync('git', args, { cwd, encoding: 'utf8' });
    git('init', '--quiet');
    const privateFiles = ['.env', '.env.mysql', '.env.test-user', '.env.production',
        'storage/runtime-key.php', 'storage/cache/session.txt', 'storage/logs/http.log',
        'storage/backups/snapshot.json', 'content/blog/cache/draft.json', 'assets/images/media/uploads/private.jpg'];
    for (const name of privateFiles) mkdirSync(path.dirname(path.join(cwd, name)), { recursive: true });
    for (const name of privateFiles) writeFileSync(path.join(cwd, name), 'FIXTURE=synthetic\n');
    assert.deepEqual(git('check-ignore', '--', ...privateFiles).trim().split('\n'), privateFiles);
    git('add', '--', '.gitignore', '.gitattributes', '.env.example', 'cli/bapXcms');
    git('add', '--force', '--', ...privateFiles);
    const tree = git('write-tree').trim();
    const archive = path.join(cwd, 'source.tar');
    git('archive', '--format=tar', '--output=' + archive, tree);
    const contents = execFileSync('tar', ['-tf', archive], { encoding: 'utf8' }).split('\n');
    assert.ok(contents.includes('.env.example'));
    assert.ok(contents.includes('cli/bapXcms'));
    for (const name of privateFiles) assert.ok(!contents.includes(name), name);
});

test('CLI validation overrides operator configuration before PHP starts', t => {
    const cwd = isolatedSource(t);
    mkdirSync(path.join(cwd, 'tests'));
    writeFileSync(path.join(cwd, '.env'), 'BAPX_TEST_MODE=0\nOPERATOR_FIXTURE=do-not-load\n');
    writeFileSync(path.join(cwd, 'tests/run.php'), `<?php
        echo json_encode([getenv('BAPX_TEST_MODE'), getenv('OPERATOR_FIXTURE'),
            getenv('BAPX_REMOTE_DB_URL'), getenv('APP_URL')]);`);
    const result = execFileSync('bash', ['cli/bapXcms', 'test'], {
        cwd, encoding: 'utf8', env: { PATH: process.env.PATH, BAPX_TEST_MODE: '0',
            BAPX_REMOTE_DB_URL: 'https://operator.example.test/remotedb' },
    });
    assert.deepEqual(JSON.parse(result), ['1', false, 'http://127.0.0.1:1/remotedb', 'http://127.0.0.1:6020']);
});
