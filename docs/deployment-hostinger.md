---
type: doc
title: Deployment Hostinger
description: Guide for Hostinger Git auto-deploy setup and production configuration.
category: docs
---
# Deployment Guide - Hostinger

## Protect installation configuration

This guide describes the Nebo reference deployment. For an independent
installation, start with the [source-only export](../README.md#prepare-an-independent-installation).
Choose a separate host, repository, domain, deployment directory, owner and
remoteDB target. Run `./bapXcms export:site ../new-practice` at a reviewed
commit. The export omits the reference content, static PWA manifest, all
images, media inventories, private configuration, storage records and caches.
Keep `config/independent-site` in the new repository and verify that it
reaches the deployed host. This file participates in source verification.
A plain Git archive retains reference content. Clones and native forks
inherit the entire history.

The reference repository has tracked installation credentials and cache files.
Treat them as exposed. Inventory and securely back up the runtime key together
with the encrypted settings it protects. Verify a recovery copy before changing
the key or its location. Coordinate re-encryption with the hosting operator
so existing integrations stay readable. Invalidate old database administration
sessions separately. Ignore rules and export exclusions cannot revoke it. Never print
the values in CI, issue comments, terminal transcripts or support requests.

Before a change that removes tracked configuration reaches a live Git checkout,
the authorized operator must complete the following cutover.

1. Check `git ls-files -- .env storage/runtime-key.php storage/cache` locally and on the deployment host. Inventory
   dependent hosts and clients by name, without recording any secret. Securely
   back up the active host configuration outside the web root and checkout.
   Verify the backup is readable only by the authorized operator and recoverable.
2. Configure an independent host-managed source for the current connection
   settings before the pull. Verify the serving PHP process and scheduled
   tasks can use them without the tracked file. Plan a maintenance window if
   the host requires restoring a private ignored file immediately after pulling.
   Keep a rollback path for both code and configuration.
3. With that protection in place, remove the tracked copy through a reviewed
   branch. A Git pull can delete the tracked file even when `.gitignore`
   excludes the same path. Verify the resulting main SHA, site profile,
   owner access, service enquiries and database readiness. On failure restore
   the protected configuration and follow the reviewed release recovery path.
4. Coordinate a separately authorized credential rotation at the provider
   with an inventory, backup and before/after access checks. Update each
   dependent installation privately. Review history remediation independently.
   Never publish a history-bearing distribution on the strength of an
   ignore rule or a passing credential-free test.

## First owner access

For a new independent installation, keep public access restricted during
setup. Have the authorized operator verify the domain, database target and
schema against the installation record. Use the existing hosted remoteDB
contract. A successful `./bapXcms db status` does not verify owner access or
the presence of site settings.

The operator must provision a dedicated owner through the installation’s
trusted account process before opening the site. Use a unique `users`
identity with the approved owner's email, `role` set to `admin` and a
`password_hash` created with PHP’s `password_hash()`. Deliver initial access
through a private channel. Keep passwords and hashes out of Git, shell
arguments, logs and issue comments. Never copy an account from another
installation, promote the first public registration or add a default
administrator to the source. If that process is unavailable, pause setup.

1. Confirm the owner can sign in at `/login` and open `/admin/site-profile`.
   Check separately that a guest and a customer cannot open the editor.
2. For a confirmed empty settings collection, follow **Review site modules**
   to **Site Settings → Site Modules**. Check both switches before choosing
   **Save Modules**. The chosen visibility applies immediately. Return to
   **Site profile** and verify the identity editor is available.
3. An existing `settings/app_settings` record needs no first save. If settings
   are unexpectedly empty, unreadable or stored under a legacy ID, verify
   the target and restore access first. Back up existing records before
   any separately reviewed migration. Never replace a legacy row to unlock
   the editor.

## Deployment steps

1. Confirm the repository and destination directory. In Hostinger hPanel,
   open **Advanced → Git** and check the **Branch** (`main`) and **Auto Deployment**.
   Nebo already uses this integration. Do not reconfigure it for a fork.
2. Keep `index.php`, `.htaccess`, `api/`, `app/`, `assets/`, `config/`,
   `content/`, `integrations/`, `storage/`, `cli/` and `views/` together under
   `public_html`. Verify direct HTTP access to private files, CLI scripts,
   `.agents/` and raw article sources is denied.
3. Use the installation's own `APP_NAME`, `APP_URL` and `BAPX_MYSQL_*`
   connection settings. The Nebo public origin is `https://www.nebowellness.com`.
   Use only the existing authorized backend. For an independent installation,
   complete the [first owner checks](#first-owner-access) before profile setup.
4. Configure provider secrets through Admin → Integrations. For mail, verify
   the installation-specific sender, recipient routing and SMTP configuration
   before enabling a queue worker. Example for an authorized account only.

```bash
*/5 * * * * /usr/bin/php /home/<account>/domains/<domain>/public_html/cli/process-mail-queue.php
```

5. Verify public pages, account redirects, owner access, service enquiry
   flows, manifests and the configured mail provider with synthetic data.
   Keep unavailable provider acceptance explicit.

The hosted shell requires `git` and PHP. It does **not** require GitHub CLI
(`gh`). hPanel auto-deploy performs the normal production pull. For manual
diagnosis or recovery:

```bash
git status --short --branch
git fetch origin
git pull --ff-only origin main
git rev-parse HEAD
```

Do not run issue, PR, or review conversations from Hostinger. Those
belong to GitHub Actions and the GitHub web interface.

One-time Git auto-deploy from `main` is configured — commits to GitHub main deploy automatically. The implementing agent must self-review, verify local and exact-head GitHub validation, merge, perform the release migrations and verify the live result. Optional external reviews must not delay a verified release:

```bash
./bapXcms update
./bapXcms ci
node --test tests/*.test.cjs
node --test tests/remote-collection-contract.cjs
```

## Verify deployed source identity

After the PR merge, record the full new `main` SHA and allow about 60 seconds
for Hostinger. From a clean synchronized checkout, run the following for Nebo.
Substitute the authorized installation origin for independent deployments.

    ./bapXcms release:identity
    ./bapXcms release:verify https://nebowellness.com

GET /is-sha-valid exposes a bounded no-store JSON check. Pass a full sha
and/or fingerprint query value; matching returns 200, known mismatches 409,
malformed input 422, and an unavailable required check 503. Without an
expected value it reports observed source evidence, not a match assertion.

The verifier compares selected source bytes and optional Git metadata. When
Git metadata is absent, source_matched_revision_unknown is explicitly not
exact Git SHA verification. Do not claim the whole application is healthy,
the complete Git tree is identical, or PHP opcode caches reflect the files.
Verify affected live workflows independently. See the
[component contract](research/rea/contracts/release-identity.md) for exact
fingerprint scope, exclusions and limitations.

## Repository Architecture

`getwinharris/nebowellness_php_cms` is the independent source repository and the
Hostinger deployment source. All issues, branches, PRs, reviews, and
customer-specific changes belong there. It is no longer a fork and has no
upstream synchronization workflow.

Validation uses the same read-only workflow in independent repositories.
Only the canonical repository enables automatic branch PR creation.
No GitHub Actions job deploys the application. Hostinger pulls the configured
production branch after merge. A separate installation owns its own releases.

## Production Logs

Production operational history belongs in remote MySQL `audit_events`, visible in Admin -> Audit Log and through `bapXcms logs`. Local `server.log` and `storage/logs/` are ignored runtime artifacts and must never be committed. Use `bapXcms logs --local` only when diagnosing the local PHP server. Do not auto-commit hosted request or error logs: they may contain customer data and each log commit would retrigger deployment.

## Vercel

This application is built for normal PHP hosting, not Vercel. Vercel's official platform is oriented around static output and serverless functions; PHP requires a community runtime such as `vercel-php`, which is not the target architecture for this MySQL-backed `public_html` app. Use Hostinger or another PHP host for production.

## Hostinger Requirements

- PHP 8.2 as used by the validation workflow.
- `mod_rewrite` enabled.
- Writable `storage/` directory.
- OpenSSL and cURL PHP extensions for encrypted settings and payment/OAuth calls.
- DOM/libxml and mbstring for safe rich-text rendering; missing DOM falls back to escaped text.

## Architecture Notes

- Frontend: PHP-rendered templates.
- Backend: PHP controllers, services, and JSON API endpoints.
- Database: the existing hosted MySQL-backed remoteDB contract. Explicit remote development mode requires a separate lowercase `/remotedb` URL.
- Build step: none.
- Email: queued in hosted MySQL and delivered by the configured Hostinger cron after SMTP is set in Admin → Integrations.

## Directory Structure on Hostinger

```text
/public_html/
  .env
  .htaccess
  index.php
  api/
  app/
  assets/
  config/
  content/
  docs/
  integrations/
  storage/
  cli/
  views/
```

## Troubleshooting

- 500 error: check PHP version, `.htaccess`, and PHP error logs.
- Data not saving: run `bapXcms db status`, then verify the `BAPX_MYSQL_*` values and hosted database permissions.
- Admin blocked: verify the admin account in remote MySQL and the current Admin -> Settings configuration.
- For Cashfree, run **Check private storage** under Admin → Integrations before
  entering a pair. Verify the saved indicator after reload and use the matching
  read-only connection check. Keep Sandbox selected until the isolated merchant
  checkout and signed callbacks pass. Each enabled campaign also needs a price.
  See the [payment and recovery contract](research/rea/contracts/cashfree-service-payments.md).
- Retain the original gateway credentials for open Razorpay orders.
- Google login not working: register the exact `APP_URL` callback in Google Cloud Console. New Nebo production setup uses `https://www.nebowellness.com/auth/google/callback`. For an apex-to-www change, register both callbacks, wait 10 minutes for active sign-ins to expire, then update `APP_URL` and retain the apex callback until the transition is complete.
- Emails not sending: check Admin → Integrations → Send a Test Email. It reports the exact SMTP error. For Hostinger use `smtp.hostinger.com`, port 465 (SSL) or 587 (TLS), the full email address as username, and a From Email matching that mailbox.

## Private agent journal storage

New session archives use a per-installation sibling directory outside
public_html, derived from the canonical application path. PHP must be
allowed to create that directory with mode 0700 and write 0600 JSON
files. If the hosting account or open_basedir policy disallows this,
new archive writes fail closed with an unavailable status; do not move
the archive into public_html to make the test pass. Configure the
hosting permission safely and verify an owner-authorized test session
before claiming live archive acceptance. Existing remoteDB v1 archives
are retained. Include the private directory in protected backups; do
not commit transcripts or expose them through web or public agent tools.

On a rollback to pre-file code, leave the private directory and backups
intact. The older runtime starts a fresh chat for file-backed sessions.
Their saved transcripts remain on disk and require a compatible release
for owner access. Do not import them into the legacy collection. Confirm
that the owner can still retrieve an existing v1 archive and verify the
deployed revision before restoring the compatible release.

## Published MCP reads

Before enabling a third-party client, verify that the deployment and grant
issuer use the same authorized store. Inspect the existing `mcp_grants`
collection on that store. On older installations with a confirmed missing
collection, use the existing schema migration for that collection alone.
A successful route check does not prove that a grant is readable.

Use the [client verification procedure](research/rea/contracts/mcp-read-transport.md)
to exercise discovery, list and a published read. Confirm that an owner tool
is unavailable and that a revoked test grant receives HTTP 401. Keep tokens
out of URLs, shell history, screenshots and tickets. Revoke only the test
grant during rollback. Leave the collection and existing clients intact.

## Uploaded images across releases

Allow PHP to create and write the installation-specific sibling directory
`.bapxcms-media-<site hash>` next to the checkout (0700, files 0600). Keep it
outside the deployment, include it in backups and preserve it across releases.
Only the final public raster image is copied. Owner records and inventory stay
in remoteDB. An upload cannot succeed without its durable copy. If moving the
installation, migrate this directory to the new path-derived name and confirm
the public URLs before switching traffic.

Before the first cutover back up any existing ignored uploads separately.
This change does not recover missing bytes from metadata or automatically
migrate legacy files. Restore older uploads at their original paths from backup
or use the editor to replace missing images. Verify a known managed URL and
picker after the next clean deployment. Keep brand assets and other storage
backups separate.
