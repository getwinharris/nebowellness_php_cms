# Versioned native site identity

Issue #172, part of #125/#121. Native REA skills: rea-wp-block-themes,
rea-wp-plugin-development. Read-only pinned source: WordPress 7.1.4 archive
SHA-256 a147146c159362778ecbbbfb07bb20ddf4e85b130f971c824e656a8f938c5f87;
wp-admin/options-general.php SHA-256
0ac15c8b3bc66d1497b611324a5ed613cd3202dbb69001acb1ba79fe5f854377
(manage_options, settings_fields, blogname, blogdescription, site icon);
wp-includes/class-wp-theme-json-resolver.php SHA-256
8c1eae3025d000dfe828e76f2630caa54084c619b1bf7d1e627108531b433bbe
(merged core/block/theme/user data). Both exact original archive members
were inspected without executing the vendor runtime.

## Runtime contract

One canonical settings record stores site_profile version 1: published,
draft, previous and can_restore. Each non-null identity has the same strict
allowlisted field schema. The owner-only /admin/site-profile route previews
the saved draft; POST /admin/site-profile/save applies one authorized
revision-checked transition. Publish commits only the saved draft, not
unsaved form values. Restore swaps with the preceding published identity
and discards the draft. All settings patches preserve unrelated fields.
The existing AuthService and CSRF gate run before the controller; the
canonical settings row lock rejects concurrent stale edits. Audit records
action metadata, not draft values or unrelated settings.

The public resolver projects only a validated published identity from the canonical settings row; a legacy fallback row cannot publish a profile. Existing
Nebo reference copy is isolated in config/reference-site-profile.php and
only enabled for the configured Nebo host (not the incoming Host header).
A separate installation without a published profile displays a neutral
identity; invalid/unavailable published data never selects a different
installation's identity. Optional empty values remain empty. The previous
logo/favicon/palette and phone/WhatsApp contracts remain authoritative.
Publishing a profile does not reset owner-selected assets or rebrand authored
page bodies. Known stale inherited artwork remains excluded; a configured
profile without a logo renders text. Public manifests use only actual
available configured PNG icon dimensions; full PWA icon generation deferred.

Public header/footer/contact, default search metadata, organization structured
data, public Markdown/OpenAPI and public/admin manifests use the profile.
Legacy reference defaults remain on the existing deployment until the owner
publishes a profile. Configured profiles do not inherit reference SEO or
social contacts. The owner editor contains a saved-draft preview and field
comparison; it is not an arbitrary HTML editor or whole-site preview.
No new table or paid dependency is introduced.

## Acceptance and limitations

- tests/site-profile.test.cjs: domain transitions, strict validation,
  two isolated in-memory settings fixtures rendered through actual PHP routes,
  public metadata and manifests, draft isolation and unavailable/unconfigured
  projections.
- tests/browser/site-profile.cjs: actual PHP contact and editor templates at
  1440/375/390 for two identities. 12 Chromium fixture scenarios, no overflow
  or page errors.
- tests/site-profile-integration.cjs: real owner routes in disposable MariaDB,
  auth/CSRF, draft/confirm/publish/restore, stale revisions, unrelated settings,
  public output and separate synthetic identities. Historical evidence only. Current CI uses the loopback contract.
- General page bodies, policies, typed service/form
  builders, interactive A2UI actions, and a second independent deployed client
  are not complete. No automatic production profile publication or customer
  record mutation is authorized by this implementation.

## Public navigation for #125 and #121

The local wp-source inventory records wp-admin/nav-menus.php with digest
0eaea073868305594d0e0378da73130b26236d31caf0383ad11a6afb10f11d02.
This is a file locator. The official [item update contract](https://developer.wordpress.org/reference/functions/wp_update_nav_menu_item/)
and [ordered menu read](https://developer.wordpress.org/reference/functions/wp_get_nav_menu_items/)
describe the relationship between destination, label, ordering, hierarchy
and rendering. The native rea-wp-block-themes and rea-wp-block-development
adaptations keep rendering and link resolution in PHP.

The existing owner and CSRF gates protect /admin/site-profile/save.
navigation_action selects a separate workflow, with a full settings revision
and a conditional remoteDB patch of settings.site_navigation. The v1 object
holds draft, published, previous and can_restore. A snapshot holds one to
24 unique typed keys, plain labels, adjacent group names and two booleans
for menu and footer visibility. Resolve links exclusively through known
routes or immutable published CMS slugs. Reserved programme and blog
branches cannot nest. An empty label uses the current destination name.
Keep the contact, account, and legal controls outside the editable list.

Public reads ignore draft and history. Missing configuration or restoration
to the original null publication uses installation defaults. Invalid public
state or a failed settings read shows an unavailable state. A dependent
read failure hides affected links and preserves other resolved destinations.
Module changes, hidden team records and unpublished pages are checked again
at resolution. Publishing requires at least one available link and rejects
visible unavailable targets. Restore swaps one previous publication and
discards the draft. Audit follows a successful write and never contains labels.

Run tests/run.php and the isolated browser command
`node tests/browser/cashfree-settings.cjs navigation`. Verify desktop,
375 and 390 px, unauthenticated access, stale and missing revisions,
CSRF, group ordering, page and team dependencies, published links, footer
visibility, native no-script disclosure, confirmation and rollback. A real
site can exercise unsaved controls without replacing the published menu.

### Saving other settings while a menu draft exists

The signed-in Settings editor hashes the full admin snapshot, including
private navigation state. Contact channels, consultation fees and the
Foundation figure compare that revision before writing only their own fields.
A concurrent change still requires a reload. Keep the draft out of public
settings and rendered form fields. The owner receives an inline result at
the redirected section even when scripts cannot run. The deferred feedback
script upgrades it to one toast. Run the handoff browser suite with a menu
draft present and verify the original navigation record after each save.

### Public header on independent installations

The layout renders the published menu and each configured contact channel
as grouped native disclosures. The menu remains a vertical list without
JavaScript. The enhanced drawer owns drilldown and focus restoration.
The contact script closes a panel when focus leaves it. A phone-only
installation reserves no space for WhatsApp. Exercise the navigation suite
with both configurations and the profile suite with and without scripts.
No change to published destinations, authorization or stored state is needed.

### Outbound mail identity

SmtpMailer reads the published identity when building a message without
an explicit sender name. The current override wins over the earlier alias,
including an explicitly cleared value. Never use a draft. If the site is
unconfigured or unavailable, omit the display name. The reference site can
use its normal reference identity. Keep the mailbox, reply address, team
inbox and SMTP credentials independent. The existing authorized integration
form persists the override. Exercise message headers and the owner form
in tests/site-profile.test.cjs, including international punctuation, encoded
word boundaries and control characters. No stored-record rewrite is needed.

### Support topics and bundled identities

The configured origin selects the reference or independent content root.
Read only a local support-navigation.yaml. Apply route gates to the path
before considering any query or fragment. Hide private account links from
guests and owners, remove empty topic groups and keep account access checks
on the destination. Without configured topics show profile contact channels,
enabled destinations and appropriate account links. Support has its own
page and social title. Independent sites ignore explicit bundled reference
logo and favicon paths at read time. Keep custom image paths and stored
settings intact. Verify both manifests, contact details, disabled modules,
custom topic files and private drafts with tests/site-profile.test.cjs.

### Owner navigation and record lists for #234

The native owner shell resolves the current route before rendering its view.
It exposes section links only for available editors and retains the existing
permission and module checks. Links and fragment focus add no writes.
The list-table reference for cms-14 separates row retrieval from display.
Here the existing controllers supply the same bounded result, the browser
filters those rows before pagination, and disabling scripts shows every
loaded row. Server pagination remains open. The secondary admin browser
suite checks both queue directions, missing context and filtered page changes.

### Reading and discovery for #101

Public navigation uses the current installation modules and the existing
published content. The optional outline reads heading text inside the active
document, keeps safe unique targets and exposes plain fragments. The server
owns the selected fee, enquiry identity, code verification and all writes.
Only published fee IDs can produce a summary. The public reading suite checks
keyboard and touch navigation, fallback states and isolated form associations.

### Menu destinations and browser verification

Use the native rea-blueprint isolation rules for synthetic guest, customer and owner sessions. The public drawer resolves the current session in PHP. Guest Login, customer Therapy requests and admin Dashboard link directly to the authorized route. Access checks remain in the destination controllers. Historical entry URLs keep redirecting. No site navigation record changes are required.

ProjectMapService reads literal internal anchors and the public destination catalogue without loading private records. The generated menu inventory combines role and module variants and resolves fragments to the owning GET route. The admin-navigation browser test activates sidebar links and verifies finder visibility. The navigation and customer fixtures exercise the rendered role menus, including default branches and no-script behavior. Verify live data and individual page actions separately.
