---
name: admin-ui
description: Use when editing owner/admin pages, CRUD forms, media library, environment editor, permissions, audit log, integrations, or admin navigation.
---
# Admin UI

- Follow the UI workflow in `AGENTS.md` and the responsive contract in `Design.md`. Record the issue, baseline, and acceptance checks before editing.
- Render records, initial form values, and native submissions in PHP templates. Use JavaScript for interactive controls, media selection, previews, and asynchronous feedback through existing routes. Load browser behavior from focused deferred scripts under `assets/`.
- For native admin POST forms, keep the selected submit button enabled until the browser has serialized the request. Use the shared form lock in `assets/admin-submit.js` for duplicate submissions. Check the actual POST body for each named action, including keyboard submission, and confirm Back restores the form. Run `tests/browser/admin-submit.cjs` in the approved browser fixture.
- Keep mutations, authorization, CSRF, validation, and audit logging in controllers and services. Local interaction state stays in the browser and persisted state comes from the server response.
- Put new and migrated styles in `assets/css/band.css`. Preserve the cascade when migrating existing template CSS and remove the corresponding duplicate rules.
- Use schema-driven resource fields and the media library for campaign, blog, and consultant media.
- At 768 and 769 px, repeatedly resize with the open sidebar, the collapsed toggle, and a non-navigation control focused. Keep focus on the visible equivalent. Chrome can clear the focused element before a media-query listener runs.
- Keep Dashboard and Enterprise Agent as direct links. Group the remaining links into Agent activity, Enquiries, Communications, Services, Analytics, Content, Appearance and Settings. Use `SettingsService::modules()` to hide optional Blog and Campaign pages in the menu and finder. Preserve existing service and CRM records.
- Campaign landing forms are schema-driven: restrict custom definitions to the supported field allowlist, validate select values against configured options, retain safe values after errors, and keep existing campaigns compatible when no custom fields are defined.
- In Campaign Pages, use visual field rows and the enquiry preview. Keep saved field keys stable through label and order changes, and report invalid definitions by row while keeping the form open for correction.
- Treat consultants as admin-managed public profiles. Their optional professional registration number is plain text and must be editable and clearable. Historical appointments remain owner-only. Do not create or display provider login credentials unless authentication is explicitly added as a separate product change.
- Validate with `php tests/run.php`; use a browser workflow for changed admin pages.

## Admin Panel Agent

The Enterprise Agent uses the authenticated owner session. It can prepare a new
hidden article for the owner to review and save. It cannot publish the article,
run the CLI or deploy changes.

### Implementation Pattern

1. `AdminController::agent()` serves `GET /admin/agent` and the permitted starters.
2. `POST /admin/agent/ask` verifies authorization and CSRF. `AgentToolRegistry`
   supplies scoped tools. Only genuine retrieval can supply record cards.
3. Verify the model label on fresh and restored replies and its absence on errors, receipts and manual forms. A 503 followed by a timeout should show both causes with Retry. Check the next turn can see only the safe failure status.
   `assets/admin-agent.js` renders the reply and approved sources. The shared
   `assets/a2ui-readonly.js` validates literal snapshots before rendering.
4. Exercise long results, keyboard focus, source links, disabled modules, retry,
   New chat and history. Verify that malformed cards preserve the ordinary
   answer. Block the progress timer script and confirm that Send still returns
   a response and New chat remains usable. Run `tests/browser/a2ui-readonly.cjs`
   in an approved browser fixture.
5. Run `tests/browser/agent-workspace.cjs` for the owner composer. Confirm the
   palette is keyboard and touch accessible, Escape restores focus, and a task
   preserves unsent text. Check direct links to collapsed diagnostics, narrow
   screens with long replies, and a provider failure with a working path to
   the relevant module. Test the real provider separately from fixture replies.

6. Exercise the owner’s Public directory with `node tests/browser/chat-tools.cjs`. Keep the composer and its pending draft intact, restore focus on Escape and show the previous transcript on return. Direct reads use only the anonymous public handlers, even while signed in. The owner page must never register browser tools or expose unapproved record links.

### Agent Permissions

Keep context aggregate, allowlisted and purpose-specific. Do not expose passwords, secrets,
full user lists, payment data, or unrelated customer records. A future write
operation needs an explicit controller/service contract, authorization, confirmation,
CSRF protection and audit event; a prompt alone is never authorization.

## AI Integration Secrets

Configured in Admin → Integrations with these fields stored in the private remoteDB `secrets` collection:

| Key | Purpose |
|-----|---------|
| `ai_api_key` | Primary credential, with legacy `agent_api_key` read support |
| `openrouter_api_key` | Masked third-route credential. A process vault value takes priority. |
| `ai_rotation` | Primary only, both Gemma models or both plus OpenRouter Free |
| `ai_failure_limit` | Consecutive failures per chat, 1–10 |
| `ai_cooldown_seconds` | Minimum shared pause after HTTP 429, 1–86400 seconds |
| `agent_model` | Model ID; defaults to `gemma-4-31b-it` |
| `api_endpoint` | Full provider API URL |

Check the AI model section at 375px and desktop with `tests/browser/owner-focus.cjs`.
Verify empty write-only inputs, saved placeholders, each chat's next model,
failure count and UTC pause expiry. A pinned diagnostic leaves routing unchanged.

## Testing

Open each sidebar group and follow its links on desktop and phone. Compare visible links with the page finder for each Blog and Campaigns setting. Check Recent runs on the current page and on arrival from another page. Report shell navigation separately from actions on populated pages.

For manual owner checks, use [ChatGPT’s built-in Browser](../../../AGENTS.md#testing)
(`@Browser`). Inspect the existing admin tab before opening another. Match
the section and field labels, then verify the response to the exact button
clicked. Saving settings and testing a saved connection are separate actions.
If only tab metadata is available, follow the linked access steps and leave
the interaction unverified. Never copy session data into a test browser.

Use authorized admin credentials for a development environment to log into `/admin`.
`bapXcms dev:user` creates a customer account. Record the blocked checks if no
development admin account is available. Exercise the affected flow in
the built-in Browser at desktop and 375px. Check applicable breakpoint edges, sidebar
and dialogs, computed overflow with long field values, keyboard focus, permission
errors, and save or delete feedback. Confirm that submitting one form preserves
values in the other forms. Record any unrun browser checks and run `./bapXcms ci`
before review.

For first-time Site profile setup, test a pre-authorized synthetic owner
against isolated empty, legacy, unavailable and initialized settings. Only a
successful empty read may offer **Review site modules**. Follow the link by
keyboard, check the selected modules, submit once and verify one audit event
and one `app_settings` record. Return to the profile editor. Check the
feedback and fragment target with scripts disabled. The wire contract in
`tests/remote-collection-contract.cjs` covers the storage boundary.

## Keeping this skill current

Update when an admin route, sidebar group, or CRUD form contract changes. The sidebar is gated by `SettingsService::modules()`; re-check both the on and off states.

- Keep admin motion brief on workspace section arrival, mobile sidebar and user-expanded groups. Allow the shared mouse accent at lower opacity with a shorter idle delay. Check that it clears over the agent composer and inputs, on keyboard navigation and with reduced motion. Preserve native focus, hit targets and immediate expanded states. Keep status values, rows and inputs still.

- CRM uses owner-only routes, no-store responses, revision guards, private notes separate from customer-visible replies, and bounded customer context. Test ownership and JSON download authorization. Follow [the native harness contract](../../../docs/agent-harness.md); no fake inference.

- Check programme payment on /admin/campaigns with keyboard and touch. Verify
  the unchecked default, required INR price from ₹1 to ₹999,999.99, decimal
  validation, preview, save, reload, Clear and disable. On the public page,
  check guest and customer guidance, changed-price rejection, and the stored
  request's original programme ID and integer paise. Only an approved customer
  request with payment enabled at submission and checkout can start a new order.
- Consultation fee cards use revision-guarded canonical settings, integer minor units and explicit draft/published visibility. Keep published display fees separate from therapy payment offers. Test draft visibility, save/reload, stale edit and the shared tool.
- From Integrations → Cashfree, follow Consultation fees to
  `/admin/settings#consultation-catalogue`. Check the amount, currency,
  published status, Allow booking and Require online payment for each service.
  Save and reload before comparing the selected service on /book. Changing
  the gateway environment alone leaves these switches untouched. Verify the
  link also works with Campaign Pages disabled.

- Blog AI proposals must come from actual completed provider inference. Show a separate review state, apply only to the unchanged editor snapshot, and never save automatically. Preserve links, images and alt text during enhancement; retain original text on errors, cancellation, stale edits or invalid suggestions. Use the route fixture and local browser acceptance in tests/browser/blog-editorial.cjs. Do not report isolated fixtures as production owner verification.

- The Site profile editor saves a bounded complete identity as a private
  draft, previews the saved fields, publishes only with explicit confirmation
  and current canonical settings revision, and restores the preceding
  published identity. Public templates and discovery must use the published
  projection, not draft/history. Reuse the existing appearance and contact
  channels. See docs/research/rea/contracts/site-profile.md; verify two distinct
  synthetic identities and stale/unauthorized requests.

- Native pages at /admin/pages use a bounded versioned section registry,
  server-generated section IDs, revision-checked native form operations,
  and an explicit saved-preview publication workflow. Section operations
  save valid draft fields only. Public /pages/{slug} and sitemap must
  resolve the published snapshot, never drafts. Keep existing clinic
  routes unchanged. See docs/research/rea/contracts/native-pages.md.

- When native page storage is confirmed absent, Pages offers only the
  owner/CSRF/confirmation-gated initialization of cms_pages. Never run
  migration from a public read. Distinguish real missing-table errors
  from permission/schema failures. The configured database path (direct
  or authenticated bridge) must enforce the same domain operation.
  Native page draft/publication/restore and media archive share the
  serving DB lock; new managed references require an active inventory
  entry, including images promoted from a draft. Preserve archive bytes.

- Live programmes, team and consultation fees are reusable page sections
  backed by the existing typed published abilities. Owners edit heading,
  intro and 1–12 display count; they cannot overwrite source records in
  the page editor. Disabled, empty and unavailable data are distinct,
  and saved preview uses the same bounded public renderer.

- PageSpeed Insights is an explicit owner POST at /admin/pagespeed/run,
  not an automatic report on GET. Use the configured public origin and
  approved general public pages, preserve separate lab/page/origin metric
  scope, show stale/access/quota/unavailable honestly and never expose keys.

- Blog authoring uses exact Markdown SHA-256 revision tokens (or new for
  create-only), a private cooperative write lock and immutable previous
  snapshots. Keep restore owner-confirmed and retain current publication
  controls. Native CLI and agent draft forms use the same save contract;
  agent drafts are hidden until separately published. See
  docs/research/rea/contracts/markdown-revisions.md.

- Exercise Edit → Cancel → New Post and confirm the new article sends
  `revision=new`, a blank editable slug and the blog type. Reset hidden
  values explicitly. Run the revision and editorial browser fixtures with
  both editor assets loaded, including 720px and 721px for comparisons.

- Check every routed owner page with a long installation name. The sidebar
  and finder must expose the same enabled routes. Match the exact path
  without query parameters. Check Pages versus PageSpeed and Agent versus
  Agent sessions. Test keyboard focus, Escape and the no-script fallback at
  375, 390, 768 and 769px. In Media verify Blog and Campaign module gates,
  working reference links and explicit confirmation for eligible uploads.

- Run the media selection browser fixture on a library containing only
  site images as well as a mixed selection. Protected uploads can copy
  links but cannot submit IDs. Changing selection clears confirmation.
  Run node tests/browser/media-library.cjs for filters, selection and preview.
  Verify archived site images disappear from authoring pickers while existing
  image URLs work. Restore the selection and check that it appears once.
  Compare rendered public image paths with the library at phone and desktop widths.

- In Cashfree settings use a separate form and hidden action for each save
  or probe. The shared submit guard disables submit buttons before form data
  is collected. Confirm in Chromium that only the intended action runs,
  blank pairs retain their values, a stale tab fails and no saved pair
  appears in HTML. Use synthetic credentials and an isolated private key for
  fixtures. Exercise both payment states in Campaigns, an invalid price,
  a reloaded price, and a disabled offer with a previously approved fee.

- Check the saved environment separately from the two credential states
  after a fresh load. Confirm no credential text reaches the DOM. Use
  `node tests/browser/cashfree-settings.cjs cash` for mode changes, missing
  private storage and the separate connection forms. Never activate a
  production checkout to test a status display.

- Before entering Cashfree credentials on a new host, run Check private
  storage. Verify a fresh read after saving and a separate read-only gateway
  connection check. A successful local encryption check proves neither
  remoteDB persistence nor provider authentication.

### Programme overview editing

Exercise **Campaign pages → Programme details** with both legacy Markdown
and sectioned records. Check keyboard reordering, hide, remove, undo and
form reset. A change of campaign must clear pending files. Confirm that a
late preview cannot replace newer text and that even a rejected preview
sends no uploads and performs no database writes. Check saved stable section
IDs, visible FAQ expansion and preservation of the original enquiry fields
and fee. Run `tests/browser/campaign-details.cjs` and
`tests/browser/cashfree-settings.cjs campaign` at desktop and mobile sizes.

For Site profile menu changes, test the separate navigation revision and
named action with the actual owner form. Check keyboard add, move, hide,
remove, mixed footer choices and group validation. A blocked script must
leave draft saving disabled. Run the isolated route scenario with
`node tests/browser/cashfree-settings.cjs navigation` and check rejected
writes, saved preview, confirmation, audit, discard and restore. Change an
unrelated setting between load and publish to verify the revision guard.

For contact changes, check the saved Support choice by value after a
reorder. Test unlisted, removed and disabled numbers, stale forms and
native no-script saves with the isolated handoff browser scenario.
Keep telephone and public WhatsApp visibility independent of Support.

For settings that share a row, exercise a complete admin snapshot with an
unpublished menu draft. Hash the canonical record before projecting fields
for display. Run `node tests/browser/cashfree-settings.cjs handoff` to verify
that contact, fee and Foundation saves preserve the draft and reject stale
edits. Check validation and success beside the redirected section without
JavaScript and a single toast when scripts load.

For Pages, run `node tests/browser/cms-pages.cjs` and
`node tests/browser/cms-images.cjs`. Verify that the suggested address
never overrides a manual edit. Check two image sections, search,
pagination, cancellation, keyboard focus, no-script path entry and an
unavailable library. Test archived uploads at save and publication through
the existing CMS/media lock. Keep production free of sample pages.

Run `node tests/browser/cms-forms.cjs` for shared programme enquiries.
Verify a single programme on two pages and two forms in one document,
including no-script rendering and an unavailable source. Keep previews
free of tokens, live inputs, answers and email requests. Confirm a saved
selection survives a temporary outage without selecting a replacement.

For shared agent results run `node tests/browser/a2ui-readonly.cjs`.
Check Enter and touch on Retrieved records, direct Tab access to sources,
no extra requests, rejection of card-only model responses and a retry
while a different draft is in the composer. Keep explicit blog draft forms
usable. Do not treat a simulated response as evidence of provider health.

### Owner form sections

Run `node tests/browser/owner-focus.cjs` for section links, keyboard access,
no-script reachability, write-only credentials, invalid fields and diagnostic
results. Check navigation against form edges as well as viewport overflow.
Verify the shared POST includes edits from inactive sections while Cashfree
and test forms stay separate. Use only synthetic values.

### Brand appearance

Keep pointer and card preferences in the existing revision-checked Appearance
form. Use the same validated settings in both PHP layouts. Preview unsaved
styles in the sample only. Verify both switches independently, all pointer
styles, palette tracking and a custom colour. Test a reload, a stale tab,
palette reset isolation and saving without JavaScript. Make sure an owner
can still preview and re-enable a disabled effect. Keep motion subdued on
dense panels and preserve keyboard focus, touch scrolling and text selection.
Run `node tests/browser/cashfree-settings.cjs handoff` for isolated controller
saves, persisted settings, public readback and audit evidence.

Run `node tests/browser/appearance.cjs` with a local Chromium fixture.
Check both sides of the artwork breakpoint, keyboard and no-script saves,
local image previews, contrast feedback, and distinct save and reset POST
bodies. Use synthetic artwork only. On production, change swatches without
saving and reload to verify persisted values. Never reset a live palette as
a test. Recheck the home link and social metadata after a missing-file test
on an independent installation.

### Page shortcuts, queues and long lists

Run `node tests/browser/admin-navigation.cjs` against synthetic owner views.
Check the native disclosures with and without JavaScript, the single current
destination and its expanded parent, and the mobile drawer at 768px and
769px. Follow Recent runs from both the finder and the Agent menu. A
same-page fragment must release the drawer and focus the destination.
Check that the phone header spans the viewport and the content uses one
gutter. Inspect focus rings, disabled buttons, table filters, long labels and
the shared primary and secondary actions on light and dark surfaces.

When changing the admin shell, compare the HTML routes in the project index
with the page shortcuts in `views/layouts/admin.php`. Check each destination
with empty and populated data. In keyboard journeys wait for the new fragment's
`hashchange` and destination focus before activating the next shortcut. Native
focus can precede an application handler that focuses the panel again.
Test keyboard focus, disabled modules and both
sides of the 768px breakpoint. Read form IDs with `getAttribute('id')` because
a child control named `id` can shadow the property. Run
`node tests/browser/admin-secondary.cjs` for queue return links, UTF-8 email
previews and paging across filtered rows. Run `node tests/browser/blog-editorial.cjs`
for editor mode selection and draft preservation. Never use customer data for fixtures.

When checking prices, compare the owner summary, public card, selected fee
and authored page with the same record. Use the currency-code option of
ConsultationFeeService::price for HTML. Preserve the public API display field.
Run the campaign browser fixture with a fractional amount and a second currency.
Check that turning off payment removes the stored price and public prompt.

Confirm the active connection survives a rejected server save and no section
name enters credential storage. Select credential removals, navigate away,
then use Back and inspect the next form submission. No removal may be checked
again automatically. Repeat with JavaScript disabled.

### Private aggregate reports

Run `node tests/browser/cashfree-settings.cjs reports` for the authenticated
router, CSRF, module gates, unavailable data, legacy rows and role rejection.
Run `node tests/browser/agent-workspace.cjs` for refresh, keyboard navigation,
delayed replies and draft preservation. Confirm totals against the linked
inbox filter and keep production counts out of public screenshots.

On `/admin`, compare the 7 and 30 day totals against synthetic confirmations,
contacts and inbox tickets. Keep the all-date queues stable while switching
ranges. Check missing, denied and stale GA4 reporting. Only show blog draft
generation with an explicit source marker. Never count it as publication.

On `/admin/agent`, wheel over a long transcript and then the composer. Check
that only the transcript moves, the document fits the viewport and the composer
stays centred in the main panel. Repeat with multiline text, short windows,
the menu and the reports dialog. Without scripts, check workflow links.

On Agent activity, verify the Agent guide and Recent runs deep links from
both the sidebar and the finder. In Enterprise Agent, check keyboard navigation, retry status without an AI avatar and real model text after recovery. Check that operator instructions and grant commands are absent from the public guide and Help blog.

## Private integration setup

Test Enterprise Agent with the AI key missing. Open Secure setup by name
and from the menu. Confirm that selecting a different provider discards
typed values and that setup does not post a chat turn. In Integrations and
chat, check that a saved input has eight placeholder dots and an empty
value, a missing input reads “Not configured” and a failed read never
suggests the key is absent. Test a stale tab and compare the Cashfree check
time after reload and after replacement. Use the isolated `cash` suite
above before checking the signed-in site with ChatGPT’s built-in Browser.

Test the shared Integrations form in two tabs. Save in one, then verify
the older tab cannot overwrite that change. Send a blank reporting ID
alongside an unrelated edit and check that the ID survives. Check that
adding a removal clears the previous confirmation and that restoring the
page clears both. Exercise missing confirmation with JavaScript disabled.
Check the audit for field names only. An unavailable provider and a
missing key are separate states. Test both with a fresh storage read.

For dashboard work, verify an owner and a denied session. Test a saved tag
without reporting access, a deferred web report, empty and unavailable sources,
and 7 and 30 day windows. Check mobile campaign labels, native daily values
and an Analytics connection without exposing any token in the page or JSON.
