---
title: bapXcms — service-first CMS and CRM
description: Independent PHP/MySQL service-first white-label CMS and CRM, with Nebo Wellness as the reference deployment.
category: root
---

# bapXcms — Nebo Wellness reference deployment

PHP 8.2 web application for small PHP hosting with a `public_html` deployment. It uses
server-rendered PHP templates, hosted MySQL as the primary runtime store, Markdown
blog posts, and file-based images. There is no SPA or frontend build step.

bapXcms is independently maintained for service-led businesses. Its target is
an owner-configurable CMS, CRM and extensible operational/ERP system with
AI-assisted editing through typed, approved operations. The separate
[bapXphpAiBackend](https://github.com/bapxmediahub/bapXphpAiBackend) is a
commerce-led CMS/CRM; neither repository is an upstream for the other.
The retail storefront and its management routes have been retired.
Service bookings, verified service payments and receipts remain in scope.
See the [product boundary and comparison](docs/product-boundary.md).


## Prepare an independent installation

For a new practice, start with a reviewed commit and run the independent
export. A clone or GitHub fork inherits the source repository’s history,
which includes installation configuration. A plain `git archive` excludes
private files but still contains reference articles, logos and legacy media.
Follow the [configuration migration](docs/deployment-hostinger.md#protect-installation-configuration)
before sharing history. Removing a file does not revoke credentials.

Use PHP 8.2, Git, Bash and tar. Choose a new directory outside the current
installation. Its parent must exist. Commit and review the desired source
first. The command reads the current Git commit and ignores working changes.

```bash
./bapXcms export:site ../new-practice
cd ../new-practice
```

The export creates a separate source tree with no Git history or remotes.
It excludes installation records, article and guide bodies, logos, images,
media catalogues, reference identity, support topics and the static reference
PWA manifest. It includes an empty journal, unpublished legal notices,
developer documentation, tests, historical research and reusable templates.
The templates and tests still contain reference examples. Keep
`config/independent-site` under version control. It prevents the reference
identity or content from being selected even if an old site URL is copied.
Review the full output before distributing it. The export does not create
accounts, configure a database or deploy anything.

Create the installation’s first local commit before adding any credentials.
Release verification uses that installation’s own revision.

```bash
git init -b main
git add .
git diff --cached --stat
git commit -m "Import reviewed bapXcms source"
```

Keep its issues, PRs, secrets, deployment and remoteDB endpoint separate.
A new installation has no automatic link to the Nebo host.

### Verify the source before configuring a host

Use PHP 8.2 with curl, DOM/libxml, mbstring, GD, OpenSSL and fileinfo, plus Git, Bash,
tar and Node 22 for validation. No provider credentials or SQL server are
needed for these checks. Use an environment without inherited site credentials.

```bash
./bapXcms hooks install
./bapXcms schema list
./bapXcms rea status
./bapXcms ci
node --test tests/*.test.cjs
node --test tests/remote-collection-contract.cjs
```

The CLI uses test mode for `test`, `smoke`, `check` and `ci`. The separate
remoteDB contract suite uses its own temporary loopback endpoint. For
browser verification, use the approved browser in the project environment.
The browser CI job runs synthetic release checks on pull requests and
eligible pushes. To include every group, open **Actions → Validate application
→ Run workflow** and select **Run all browser groups in addition to release smoke**.

#### Repeat the browser checks

Use an approved Linux environment with Google Chrome installed, Node 22,
Bash and the PHP extensions above. The runner tests the **committed HEAD**
of the current repository. For an independent installation, make the initial
local commit first. The runner rejects installation files in the archive,
uses a temporary profile and does not inherit site credentials. Install the
test driver outside the application.

```bash
tools=$(mktemp -d)
npm install --prefix "$tools" --ignore-scripts --no-audit --no-fund --no-package-lock --no-save playwright@1.66.1
export NODE_PATH="$tools/node_modules"
bash tests/browser/verify.sh smoke
# Run the remaining groups sequentially when broader coverage is needed.
(set -e
for group in public owner content accounts settings; do
    bash tests/browser/verify.sh "$group"
done
)
```

| Group | Roles and journeys exercised |
| --- | --- |
| `smoke` | Click each admin sidebar link, Recent runs and Agent guide on phone and desktop. Check the business period selector and that long conversations scroll independently of the composer. Compare the finder with the sidebar for each combination of Blog and Campaigns. Check no-script menus. The separate `owner-routes` run follows links through the PHP router and controllers with synthetic data, resolves cross-page fragments and activates cross-page shortcuts on desktop. Guest, customer and owner chat tools, keyboard controls and failure recovery. The session WebMCP suite uses a registration shim in Chromium and checks every permitted read through the PHP router, including rejection after a role change. Media search, protected selection, confirmation, archive and restore. Simulated checkout, reconciliation and private receipt access. Team portraits, missing media, selection and no-script profiles for small and larger teams. |
| `public` | Public pages, footer icons and keyboard navigation, legal documents, enquiries, Support directory, handoff and sources, and read-only result cards on both chat surfaces. |
| `owner` | Owner tables, submit and Back behavior, section navigation and shared-form validation, owner report permissions and counts, appearance, profile, AI diagnostics and PageSpeed reports. |
| `content` | Native page editing, form embeds, image selection, programme details and article suggestions and revisions. |
| `accounts` | Customer menu and logout, sign-in and programme return, write-only payment settings programme pricing and the five-step consultation flow. |
| `settings` | Guest and owner links, Programs and Blog branches, owner navigation editing, publication and restoration, contact settings and the Support handoff. |

The tests use intercepted responses or temporary PHP and remoteDB fixtures
on loopback. They exercise selected transitions, not every control on every
page. They do not establish production permissions, data persistence, inbox
delivery, provider availability or real settlement. Verify the affected live
journeys separately after release.

### Configure the new site

1. Have the authorized operator prepare an isolated backend with the
   existing remoteDB contract and [verify first-owner access](docs/deployment-hostinger.md#first-owner-access).
   Public registration and `dev:user` create customers. Schema initialization
   alone does not create a first owner. The database status check confirms
   connectivity only.
2. Follow [local setup](#local-setup). Use your own URL and connection
   credentials. Keep provider keys in Admin → Integrations. Leave external
   mail, sign-in, tracking and payments unconfigured until their targets and
   consent requirements have been reviewed for this installation.
3. Sign in as the owner and open **Site profile** at `/admin/site-profile`.
   On a new site with empty settings, choose **Review site modules**.
   Check which sections should be public, choose **Save Modules**, then
   **Return to Site profile**. This first save creates `settings/app_settings`.
   If you expected existing settings, stop and verify the target with the
   operator. Leave legacy records in place for a reviewed migration.
   Save and preview your identity draft before publishing. Set the logo,
   favicon and palette in **Appearance → Brand appearance** and contact channels in **Admin → Settings**.
   Artwork previews stay local until you save. A new installation displays
   custom artwork after profile publication. Saving colours updates the site
   immediately. **Reset colours** keeps the saved logo and browser icon.
   Re-upload missing files after moving hosts or restore the original files
   to their saved paths.
4. Add the practice’s own articles, images, policies, services, support
   knowledge and programmes before going live. Check practitioner details
   and permissions for every photo. Replace both starter legal notices
   with approved documents.
   Follow the [installation content guide](content/site/README.md) for
   articles, customer guides, categories and legal documents.
   On independent hosts, keep optional Support topics in
   `content/site/support-navigation.yaml`. Move any custom topics previously
   kept at `content/support-navigation.yaml` to that installation path.
   Omit the file to use published contacts, enabled services and the current
   visitor’s account options. Upload the practice’s own logo and favicon
   under Appearance.
5. Check the public site, contact links, email sender, SEO, `/manifest.json`,
   `/admin/manifest.json`, `/openapi.json` and both agent surfaces for
   reference content and unpublished drafts. Test a second synthetic brand,
   owner-only access, unavailable storage and a fresh PWA install. Use the
   Browser on desktop, at 375px and at 390×844 for public pages. Verify the
   deployed commit separately from these functional checks.

### Navigation for a new installation

[Edit the primary menu](docs/admin-guide.md#edit-the-public-menu) under
**Site profile**. The public drawer and Explore footer use one ordered list.
An installation without a saved menu gets module-aware defaults. A menu
draft and its history stay private.

```mermaid
flowchart LR
    Editor[Site profile] -->|Owner and revision checks| Draft[Menu draft]
    Draft --> Review[Saved preview]
    Review -->|Confirm| Published[Published menu]
    Published <-->|Restore| Previous[Previous menu]
    Published --> Resolve[Resolve visible destinations]
    Pages[Published CMS pages and enabled modules] --> Resolve
    Resolve --> Drawer[Public menu]
    Resolve --> Footer[Explore links]
```

### Editing pages and choosing images

[Create a page](docs/admin-guide.md#create-a-page) with a permanent address.
Choose an active library image for an Image and text section, describe it,
and review the saved draft before publishing. Add the published page to the
menu separately.

```mermaid
flowchart LR
    Library[Active local images] --> Select[Choose image]
    Select --> Form[Unsaved section]
    Form --> Guard[Owner, CSRF, revision and media checks]
    Guard --> Draft[Private page preview]
    Draft -->|Confirm publication| Live[Public page]
    Live -->|Optional| Menu[Menu editor]
```

### Editing programmes

[Programme editing and preview](docs/admin-guide.md#edit-and-preview-programme-details)
covers the original Markdown body, optional ordered text and FAQs, enquiry
fields and payment settings. The same validated visible content feeds the
public page and published information tools.

#### Current programme data flow

```mermaid
flowchart LR
    Owner[Campaign editor] --> Gate[Owner, module, CSRF and revision checks]
    Gate --> Validate[Validate Markdown and typed sections]
    Validate -->|Preview only| Preview[Private overview]
    Validate -->|Save| DB[(campaign_pages)]
    DB -->|Published records| Visible[Visible content]
    Visible --> Page[Public programme page]
    Visible --> Tools[Published knowledge and API]
    Page --> Form[Programme enquiry]
    Form --> Approval[Owner approval]
    Approval -->|Enabled and priced| Payment[Signed-in customer checkout]
```

The preview creates no enquiry or payment. The approval path requires a
valid offer, an enabled gateway and the customer's own request.

#### Reuse a published enquiry form

In Pages, add **Programme enquiry form**, select a published programme
and save a draft. The programme owns its questions, verification and fee.
A published page always uses the current form. The owner preview cannot
send enquiries or codes. See the [owner guide](docs/admin-guide.md#reuse-a-programme-form).

```mermaid
flowchart LR
    Editor[Pages] --> ID[Programme ID in saved section]
    ID --> Publish[Check current publication and owner confirmation]
    Source[Published campaign] --> Publish
    Publish --> Page[Published page]
    Source --> Form[Current enquiry form]
    Page --> Form
    Form --> Submit[Campaign submission and receipt]
```

[Issue #125](https://github.com/getwinharris/nebowellness_php_cms/issues/125)
also tracks reusable FAQ and call-to-action definitions. Those remain planned.

```mermaid
flowchart LR
    Library[FAQ and action library] -.-> Draft[Page or programme draft]
    Draft -.-> Check[Owner preview and approval]
    Check -.-> Revision[Published revision]
```

## Start here

| Question | First source | Then verify |
|---|---|---|
| What are the agent rules? | `AGENTS.md` | matching `.agents/skills/*/SKILL.md` |
| Does a route/service/view/collection exist? | `docs/project-index.json` | original PHP/schema file |
| How is a request wired? | `.agents/map.mmd` | `app/routes.php` → controller → service → view |
| Which articles belong to this installation? | `./bapXcms read blog` | [Installation content](content/site/README.md) |
| Where is a source article or image? | `.agents/index.yaml` narrow concept/filename search | returned Markdown/image path |
| What is the database shape? | `storage/schema/collections.php` | owning service/admin form |
| What is a live editable value? | hosted records through `DatabaseService` | configured lowercase `/remotedb` endpoint |
| Which REA skill should I use? | .agents/REA/README.md | ./bapXcms rea skills and native adaptation routing |
| What remains from REA research? | docs/research/rea/progress.md | canonical register, pinned evidence and acceptance tests |
| What controls UI? | `Design.md` | `assets/css/band.css` and PHP view |

Do not read all of `.agents/index.yaml`. Read its discovery header, copy the applicable narrow
query, open the returned original source, and stop when the source answers the question.

```bash
sed -n '1,/^concepts:$/p' .agents/index.yaml
rg -n -B4 -A14 'path: "/campaigns"' .agents/index.yaml
rg -n -B4 -A14 'id: "schema:campaign_pages"' .agents/index.yaml
rg -n -B4 -A12 'filename: "<image-name>"' .agents/index.yaml
```

Use the [feature lookup guide](docs/README.md#feature-lookup) for common workflows
and the [release guide](docs/releases.md) and [changelog](docs/changelog.md) for history.

## Source-of-truth boundaries

- Admin-editable services, consultants, campaign pages, enquiries, users, settings,
  secrets, and related records use the existing hosted database through
  `DatabaseService`. Keep its deployed backing implementation in place.
- Use the configured lowercase `/remotedb` endpoint for an authorized isolated
  environment. Contract tests use temporary synthetic loopback records.
  Never copy customer or production catalogue data into local fixtures.
- Articles and guides use Markdown with YAML frontmatter. Independent sites
  use `content/site/blog/posts/`. The Nebo reference uses `content/blog/posts/`.
- Image binaries live under `assets/images/` or the writable upload location.
- `storage/schema/collections.php` is the canonical database schema.
- `MediaService` stores new upload metadata in MySQL `media_files`; bundled media and legacy YAML are protected compatibility inputs.
- In `docs/project-index.json`, `menus` lists possible internal GET paths by template across roles and module settings. Fragments share their page route. Dynamic page and category destinations use slug patterns. Check actual availability, focus, fragment targets and actions separately in the browser.
- Generated maps and indexes point to originals; they are navigation artifacts, not
  alternate sources of truth. The knowledge index records the path `/remotedb`.
  The application resolves its own endpoint from the installation configuration.
  Running `./bapXcms update` on a configured host must produce the same tracked
  index as a clean import of the same source.
- GitHub issues are the sole backlog; AGENTS.md and Design.md hold durable
  engineering and product rules. Do not maintain separate local task or
  objective ledgers. The private generated developer map and knowledge index
  are in .agents/; the docs inventories stay under docs/.

## Repository layout

```text
app/routes.php                  HTTP route registry
app/Controllers/               request/auth/response handling
app/Services/                  domain and persistence boundaries
views/                         server-rendered PHP templates
assets/                        CSS, JavaScript, and image binaries
content/site/blog/posts/       Installation articles and customer guides
content/blog/posts/            Nebo reference articles and customer guides
storage/schema/collections.php canonical MySQL schema
docs/project-index.json        generated existence inventory
.agents/map.mmd                generated dependency graph
.agents/index.yaml             generated concept/relationship router
tests/run.php                  application regression suite
```

## Local setup

In a source-only installation, copy `.env.example` to a private `.env` if
one does not already exist. Never overwrite a host configuration. The file
is ignored in new installations. Ignore rules do not untrack legacy copies.
Set `APP_URL` to the site's own origin. For a separate development endpoint,
set `BAPX_DB_MODE=remote` and `BAPX_REMOTE_DB_URL` to its full lowercase
`/remotedb` URL. Set the connection password for that endpoint. Never
use a production customer database for a test install.
Application credentials are managed through Admin → Integrations and stored in the
MySQL `secrets` collection; never put real values in tracked files.
Use `APP_NAME` and `APP_URL` for installation configuration. The published
site profile supplies the public identity.

```bash
./bapXcms help
./bapXcms map
./bapXcms schema list
./bapXcms serve
```

The development server runs at `http://127.0.0.1:6020`. Store only synthetic
browser-test credentials and the test customer ID in an ignored
`.env.test-user`. Never print or commit them.

## Verified project commands

```bash
./bapXcms route:list             # registered routes and owners
./bapXcms skills                 # tool-compatible project skills
./bapXcms db status              # direct/remote database readiness
./bapXcms db cashfree-check      # authenticated host check of the saved environment, no order
./bapXcms schema show campaign_pages
./bapXcms read blog [slug]       # all local articles, including drafts
./bapXcms write blog [slug]
./bapXcms read docs [slug]       # help-category guides only, also read doc
./bapXcms write docs [slug]
./bapXcms blog:image <slug> <image> [options]
./bapXcms dev:user --dry-run
./bapXcms logs --limit 20
./bapXcms rea status             # computed component progress
./bapXcms update                 # regenerate REA progress, maps and indexes
./bapXcms ci                     # lint, tests, drift validation, smoke
```

Run these article commands in the same installation with the same `APP_URL`
as its web editor. Omitting the slug lists the selected collection on reads
and starts a new draft on writes. Keep private drafts out of shared logs.

There is no `bapXcms tui` or agent-orchestration CLI. Web QA uses the active coding
client's browser capability and is not part of the application runtime.

## Request architecture

```text
app/routes.php
  → app/Controllers/*Controller.php
    → app/Services/*Service.php
      → DatabaseService
        → hosted MySQL directly
        → <APP_URL>/remotedb fallback
  → views/**/*.php
```

Database transport, HTTP, and invalid-response failures must surface as errors; an
outage must never be rendered as a legitimate empty catalogue.

## Validation

Run the smallest relevant check while working, then the full suite before publishing:

```bash
php -l path/to/changed.php
./bapXcms update
./bapXcms ci
```

For UI changes, test the actual route at desktop and 375px mobile. Terminal smoke tests
do not replace browser validation.

## Validation and release ownership

With Actions enabled, `.github/workflows/ci.yml` validates pull requests and
pushes to `main`, `codex/**`, `fix/**`, `feat/**` and `bapX/**`. Run it manually
for other branches. It uses read-only repository access, synthetic loopback
settings and a disposable checkout. It does not deploy. Automatic branch PR
creation is restricted to the canonical repository. Independent installations
open their own PRs and explicitly configure their own hosting.

## Nebo deployment

`getwinharris/nebowellness_php_cms` is the deployment repository. The one-time Hostinger
Git integration tracks `main`; changes merged to `main` are pulled to the live site at
https://nebowellness.com/. After merge, verify the deployed revision and live route health—merge
status alone is not deployment proof. See `docs/README.md`, `docs/deployment-hostinger.md`,
`AGENTS.md`, and `docs/systematic-map.mmd` for the verified navigation and operating contracts.

For native browser execution, run `BAPX_NATIVE_WEBMCP=1 node tests/browser/session-webmcp.cjs` with a compatible Chrome build. This enables experimental browser features in an isolated profile and exercises real registration, discovery and invocation against the synthetic router. The ordinary smoke run uses a registration shim.


### Consultation scheduling

In Admin → Settings → Consultation fees, publish service cards and set booking hours. Configure visit modes, start intervals, time zone, breaks, closures, notice, booking horizon and temporary holds. Save each section before editing the next. Online payment is optional per service and requires configured Cashfree credentials. Enable a code only after configuring email or Twilio Verify under Admin → Integrations and testing delivery. Check new visits under Admin → Sessions. Programme enquiries retain their separate approval process.

Run `node tests/browser/cashfree-settings.cjs booking` with the browser dependencies above for the isolated booking journey. The local fixture cannot prove live record locking or payment settlement.

Run `node tests/browser/cashfree-settings.cjs cash` to exercise credential
placeholders, connection history and the owner setup scenarios in
`tests/browser/owner-integration-setup.cjs`. In Enterprise Agent, select
**Set up integrations** or type “configure Cashfree”. Enter keys only in
Secure setup. The form submits directly to Integrations and never needs
a working model. After saving, run the separate connection check.
The CLI equivalent uses the authenticated remoteDB endpoint and reports only
environment, result and time. The result applies to the saved configuration
and confirms neither a paid booking nor settlement.
