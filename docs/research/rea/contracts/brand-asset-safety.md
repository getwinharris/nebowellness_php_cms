# Native appearance upload boundary

Issue #170, part of #125/#121. Owner-only, CSRF-protected appearance edits
require the revision of the canonical settings record. A legacy-only or
unavailable record disables editing rather than creating a partial canonical
row. All ordinary settings patches merge under a row lock; stale appearance
edits fail without replacing other settings. Administrator credential edits
patch only submitted credential fields.

- Logo: PNG or JPEG, maximum 512 pixels per axis and 100 KiB.
- Favicon: PNG or PNG-compressed ICO, maximum 64 pixels per axis and 50 KiB.
  Every ICO directory entry and embedded PNG must pass bounds and decoding
  checks. New SVG and opaque DIB icon uploads are unsupported; existing
  published artwork is preserved.
- Client filenames, MIME and sizes are not authoritative. Inspect actual
  size, format and dimensions, then decode every accepted raster payload.
  New uploads require PHP GD decoding; if unavailable, fail closed without
  changing the previous artwork. MIME detection falls back to server-side
  image metadata. Store only real HTTP uploads under immutable server-selected
  names. Public brand routes accept simple image filenames.
- Validate all inputs before moving either file. If a later file move fails,
  remove only files staged by that operation. Register each successfully
  staged asset in MySQL media_files before publishing the settings reference.
  After an uncertain database outcome, retain the uniquely named safe files
  and any inventory entries; do not risk deleting a published asset.
- Persist only changed appearance fields. Validate hex colors and text/link
  contrast against the revision-checked palette; explicit reset persists
  safe defaults. Revalidate stored colors before emitting CSS.
- Separate persistence success from audit logging. Never delete replaced
  artwork automatically; managed brand files share the media archive workflow
  and its live reference protection. Archive preserves the original URL.

Tests: node --test tests/brand-assets.test.cjs covers the palette and shared
multipart helper with real uploads, corrupt and oversized images and
immutable names. tests/brand-appearance-integration.cjs exercises the real
admin routes with a disposable local MariaDB database, including role/CSRF
gates, canonical and stale-revision rejection, unrelated settings preservation,
media provenance, archive protection and concurrent settings patches.
The integration suite runs in CI with a test-only local database. Neither
fixture is production owner acceptance; a complete configurable site-profile
editor is still pending.

## Independent site setup and appearance

For #121 and #125, the native rea-blueprint adaptation follows the pinned
wp-admin/includes/schema.php initialization and wp-admin/options-general.php
settings separation. Use the existing authenticated owner and explicit
Site Modules save. A successful read with no settings offers a link from
Site Profile. Preserve legacy rows and fail closed for unavailable storage.
The first owner remains a hosting prerequisite. The module form uses its
existing permission, CSRF, update and audit path. It creates no account.

The Appearance form sends a revision and bounded uploads. Local previews
hold temporary object URLs in the browser. Colour reset uses a second form.
BrandAssetService::prepare ignores any file or removal field on a reset,
including older combined submissions. Neither action deletes artwork.
SiteProfileService::imagePath suppresses unavailable files without a write.
Public displays fall back to the installation name or existing reference
defaults. Restoring the file restores the saved selection. Only a published
identity displays custom artwork on an independent host. Colours take effect
on save. The foreground for primary buttons uses black or white for contrast.

Check the real-transport loopback in tests/remote-collection-contract.cjs,
tests/site-profile.test.cjs, tests/brand-assets.test.cjs and the isolated
tests/browser/appearance.cjs. Confirm successful publication separately
before enabling public access on a new host.

### Library visibility and reference artwork (#244)

Following the native rea-blueprint and rea-wp-interactivity-api guidance,
the media list combines existing local artwork and legacy labels by URL.
Managed upload and brand paths rely on their original media_files records.
Hidden directories, symbolic links and unregistered managed files stay out.
For a bundled image, a stable ID identifies a library-visibility preference
in media_files. The serving operation resolves the ID against its own scan
under the existing media lock. An unknown ID or conflicting row cannot
change a file. Existing page references and uploaded source records remain
intact. The archive and restore commands only affect inventory visibility.
The shared authoring pickers select active compatible local files.

Run the remote collection contract with a disposable application tree to
verify root, editorial, legacy and icon inventory, linked file rejection,
repeated archive, restoration and original bytes. Run both browser media
suites for keyboard, preview, filters, mobile layouts and protected choices.

### Durable library uploads (#260)

The native media flow retains the existing public URL and remoteDB metadata
contract. MediaService validates and copies the final raster into an
installation-scoped sibling before registering the upload. A failed copy
rejects the upload. Only the managed URL pattern maps to this store, using
an exact path digest. Directories, links, wrong image types and replacement
writes are rejected. The front controller serves missing public copies on
GET and HEAD without starting a session. Library selection and site profile
validation also resolve those copies. Archive remains a reversible inventory
operation. This does not migrate legacy files or change brand uploads.

Run tests/managed-media.test.cjs with Node and the remote collection suite.
Verify public image decoding and picker availability across an actual
deployment independently of the isolated directory replacement.

## Pointer and card preferences

Issues #278 and #279 use the native `rea-wp-block-themes` adaptation.
The settings form and permission boundary in the pinned
`wp-admin/options-general.php` inform the existing owner Appearance editor.
Both layouts render the same validated preferences without a new settings
endpoint, generated code or a client-side storage dependency.

- The owner form reads the same snapshot as its revision. A valid CSRF token
  and current revision are required to change `settings.interaction`. The
  patch contains explicit on/off values for pointer and cards, a named style
  and either a hex colour or an empty value that follows the brand palette.
  Invalid submissions fail before uploads or publication. An unrelated
  settings save, palette reset or legacy form preserves the preference.
- Missing preferences resolve to Orbit, brand colours and card feedback on.
  Those choices also restore the original pointer. Turning either feature
  off leaves the other independent and preserves native control states.
  Preview is local to the sample. Reduced motion and forced colours take
  priority over the decorative pointer.
- Exercise the real owner save, stale revision, no-script form, audit and
  public reload through the handoff case in tests/browser/cashfree-settings.cjs.
  Check preview, touch, keyboard, disabled and motion preferences in the
  browser. Live owner persistence requires a separate authorised save.
