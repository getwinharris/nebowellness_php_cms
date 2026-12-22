---
type: doc
title: Deployment Hostinger
description: Guide for Hostinger Git auto-deploy setup and production configuration.
category: docs
---
# Deployment Guide - Hostinger

## Deployment Steps

1. In Hostinger hPanel, open **Advanced → Git** and connect the GitHub repository to `/public_html`.
2. Enable **Auto Deployment** for the production **Branch** (`main`) so merged commits deploy automatically.
3. Upload the current `main` build to `/public_html` with Git or FTP when doing a manual recovery deploy.
4. Keep `.env`, `index.php`, `.htaccess`, `api/`, `app/`, `assets/`, `integrations/`, `storage/`, `cli/`, and `views/` together.
5. Set `APP_URL=https://www.nebowellness.com` and configure `BAPX_MYSQL_HOST`, `BAPX_MYSQL_PORT`, `BAPX_MYSQL_DB`, `BAPX_MYSQL_USER`, and `BAPX_MYSQL_PASS` in `.env` for direct hosted MySQL access.
6. Configure application secrets from Admin -> Integrations; they are stored in remote MySQL, not `.env`.
7. Set a Hostinger cron job for queued mail after SMTP is configured:

```bash
*/5 * * * * /usr/bin/php /home/<account>/domains/<domain>/public_html/cli/process-mail-queue.php
```

8. Smoke test public pages, account redirects, admin login, API endpoints, checkout configuration, and the mail queue.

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
bapXcms update
bapXcms ci
```

## Verify deployed source identity

From a clean, synchronized canonical checkout run:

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

A reusable white-label PHP/AI backend package should be published later as a
separate repository and product. Do not reconnect this deployment repository
to `getwinharris/bapXphpAiBackend`.

## Production Logs

Production operational history belongs in remote MySQL `audit_events`, visible in Admin -> Audit Log and through `bapXcms logs`. Local `server.log` and `storage/logs/` are ignored runtime artifacts and must never be committed. Use `bapXcms logs --local` only when diagnosing the local PHP server. Do not auto-commit hosted request or error logs: they may contain customer data and each log commit would retrigger deployment.

## Vercel

This application is built for normal PHP hosting, not Vercel. Vercel's official platform is oriented around static output and serverless functions; PHP requires a community runtime such as `vercel-php`, which is not the target architecture for this MySQL-backed `public_html` app. Use Hostinger or another PHP host for production.

## Hostinger Requirements

- PHP 8.0 or newer.
- `mod_rewrite` enabled.
- Writable `storage/` directory.
- OpenSSL and cURL PHP extensions for encrypted settings and payment/OAuth calls.
- DOM/libxml and mbstring for safe rich-text rendering; missing DOM falls back to escaped text.

## Architecture Notes

- Frontend: PHP-rendered templates.
- Backend: PHP controllers, services, and JSON API endpoints.
- Database: direct hosted MySQL via `.env`, with `APP_URL/remotedb` as the developer/agent fallback.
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
- Razorpay disabled: add live key ID and secret in admin integrations.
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
