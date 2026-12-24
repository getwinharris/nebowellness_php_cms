---
name: deployment
description: Use when editing Hostinger deployment, Git auto-deploy, environment, permissions, cron, or production setup documentation.
---
# Deployment

- Follow the root `AGENTS.md` repository contract for deployment documentation edits.
- Treat `getwinharris/nebowellness_php_cms` as the only agent working repository and deployment source. It is independent and unforked.
- Keep deployment guidance aligned with PHP shared hosting, `public_html`, writable `storage/`, and Git auto-deploy.
- `.env` is installation-specific. Check `git ls-files -- .env` before changing tracking. Legacy tracked files survive ignore rules and may be deleted by a pull. Follow the backup and cutover in docs/deployment-hostinger.md. Keep safe placeholders in `.env.example`. Admin credentials and API secrets belong in Admin settings/integrations backed by hosted MySQL, never in tracked files.
- Do not add an upstream remote or fork-sync workflow. Use `./bapXcms export:site <new-directory>` from a reviewed commit for a separate installation. Keep `config/independent-site` in the export and verify its source fingerprint. A plain archive still includes the reference site’s media. Verify export exclusions, its own target and a credential-free validation run. Never assume a fork inherits authorization to deploy Nebo.
- GitHub Action comments use the generic `github-actions[bot]` identity unless a registered GitHub App installation token is supplied. Configure `BAPXAI_APP_ID` and `BAPXAI_PRIVATE_KEY` for the `bapXai` App; upload `assets/images/bapXfavicon.png` as the App badge in GitHub settings.
- Read production operational history from remote MySQL `audit_events` with `bapXcms logs`. Never commit hosted logs, local `server.log`, or browser-test output to Git.
- Do not introduce Node build, SPA deployment, or serverless assumptions.
- Before committing, run `bapXcms update`. Before creating or merging a PR, run non-mutating `bapXcms ci`; it validates tests, both generated maps, and `cli/smoke-local.php`.

## Hosting Infrastructure

- **Host**: Hostinger shared hosting / VPS
- **Auto-deploy**: merge/push to deployment `main` → Hostinger Git integration pulls production
- **CI**: GitHub Actions (`bapXcms ci`) runs read-only for PRs, manual dispatch and eligible branch pushes, including forks with Actions enabled
- **Database**: Remote MySQL (production), direct connection or `/remotedb` fallback
- **AI Model**: Configured in Admin → Integrations, stored in MySQL `secrets` table
- **Hosted tools**: plain `git` and PHP; GitHub CLI is not a Hostinger dependency

## CI/CD Pipeline

These steps apply to the Nebo reference installation.

1. Developer / Agent pushes a branch to `getwinharris/nebowellness_php_cms`
2. The branch/PR workflow runs repository checks and may create/update an eligible PR according to `.github/workflows/branch-pr.yml`
3. The implementing agent self-reviews, fixes findings, verifies exact-head CI, and merges to deployment `main`; external review bots are optional.
4. The already-configured Hostinger Git integration pulls deployment `main`; this is
   a one-time hosting setup, not a per-release manual configuration step
5. Run ./bapXcms release:verify https://nebowellness.com from synchronized main. Record source fingerprint and optional Git revision separately; unknown metadata never proves the exact SHA. Verify affected live flows independently. A merge or matching source alone is not complete acceptance.

## Testing

Use [ChatGPT’s built-in Browser](../../../AGENTS.md#testing) (`@Browser`) to
repeat affected live journeys after deployment. Record the controls used and
the resulting page state separately from revision checks and automated
fixtures. If the thread can only open tabs, follow the linked access steps
and keep the unverified live checks open.

Confirm `./bapXcms ci` is green **before** merging to `main`. `main` is the Hostinger deployment source, so a red build can still reach production — check CI status explicitly rather than assuming.

### Browser validation

Check **Browser (smoke)** on the same revision as the application checks.
Use the manual **full_browser** input for a wider release review. Follow
[Repeat the browser checks](../../../README.md#repeat-the-browser-checks)
to run one group from a committed revision in an approved Chrome fixture.
`tests/browser/verify.sh` archives HEAD and runs each group serially. Never
copy private environment files or grant browser jobs production secrets.
Keep the Playwright package pin aligned in the script, workflow and README.

Register new browser entry points in the relevant group. The customer,
checkout, programme authentication, menu and contact modules export helper
functions. Execute them through `cashfree-settings.cjs` with the matching
mode, since running a helper file directly performs no checks. Keep fixtures
usable without reference media. Check the independent package after its
first commit. A passing fixture does not replace post-release verification.

## Keeping this skill current

Update when the host, deployment trigger, or required PHP version changes.
