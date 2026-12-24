---
name: frontend-php
description: Use when editing public, account, programme, service payment, contact, support, or other customer-facing PHP templates.
---
# PHP Templates, JavaScript, and CSS

- Follow the UI workflow in `AGENTS.md`. Capture the issue, owning files, baseline, and acceptance checks before editing.
- Read and follow root `Design.md` before changing any customer-facing UI. Treat it as the canonical token, typography, component, and responsive contract.
- Capture the current desktop and mobile page before editing. Validate the complete customer path from first viewport through primary action and authenticated result, not only isolated markup.
- Before using a browser capture as blog/help media, wait until every represented image reports `complete` with a non-zero `naturalWidth`, reveal content is visible, and no loading skeleton or empty data state remains. Inspect the saved bitmap before attaching it with `bapXcms blog:image`.
- Start manual checks in the native in-app tab as described in AGENTS.md. Reserve `bapXcms dev:user` for isolated customer development checks. Keep `BAPX_TEST_USER_PASSWORD` only in ignored operator configuration.
- Render landmarks, links, initial values, and native forms in PHP. Use JavaScript for fragment navigation, client-side filtering, and interactive controls when they need browser state. Reuse existing scripts or add a focused deferred script under `assets/`. Keep essential content and ordinary navigation and form submissions usable without enhancement.
- Templates consume controller-provided data and existing services; they never read databases, local YAML catalogues, or generated indexes directly.
- For the shared chat directory, use `node tests/browser/chat-tools.cjs` and `node tests/browser/support-directory.cjs` with the approved browser fixture. Verify anonymous GETs only, no automatic fetch on open, keyboard access to the exact form link, an unchanged draft after failed inference and a distinct empty state. Repeat with guest and customer sessions, disabled programmes and no script.
- For WebMCP, compare the browser's registered tools with the enabled public GET operations in /openapi.json. Use the [published reads contract](../../../docs/research/rea/contracts/webmcp-published-reads.md). Verify real browser discovery and invocation separately from a JavaScript mock. Check session-webmcp.cjs for owner and Support permissions at discovery and call time. Verify disabled modules, forged identities and stale sessions fail closed. For Team, check computed portrait filters after every selection and verify the unenhanced reading order.
- Use `assets/css/band.css` for shared and component styles. When moving affected rules from inline CSS, preserve the intended cascade and remove the superseded declarations. Use semantic classes and data attributes as JavaScript hooks.
- Preserve the product's real routes and content. Apply the design system surgically instead of copying reference-product labels or scaffolding parallel components.
- Compare customer copy revisions against the rendered sections and current route data. Keep shared Foundation wording consistent, verify owner-managed Team credentials and professional registration numbers in both unenhanced and enhanced profiles; never resurrect hidden profiles via named defaults, and publish clinic contact channels only for numbers confirmed for that channel. Link Resources to real published assets or an enquiry. Describe clinical services without turning intended outcomes into guarantees.
- Exercise a second installation with synthetic identity, no logo, missing media and disabled modules. Check the visible header name on phones, profile contact links, programme covers without images, the install instructions, and recovery fields by label. Confirm the reference artwork, testimonials, social links and developer credit stay on the reference deployment.
- Test the native menu and each submenu. Check Back and Escape focus restoration, backdrop dismissal, desktop-to-phone resizing with a submenu open, consultation access, and filtered fragments emitted from the drawer. The no-JavaScript disclosures should expose the same links.
- When programmes share a filter, compare their cover icons, names and detail links before and after filtering. Check caption and arrow insets, wrapped titles and aligned actions with and without a duration. Confirm that pointer hover adds no frame and keyboard focus is visible. Check photo reveal on hover and keyboard focus, visible photos with reduced motion and touch, and a usable fallback for unfamiliar categories. Verify the two Workplace wellness cards at 743px and 744px and follow the corporate enquiry link.
- For campaign page work, follow the published listing into a detail page. With a published schedule and bookable service, follow each visible booking link to /book, check embedded programmes, verify no unused form tokens or OTP assets, and confirm a single closing action on phones. Check computed heading weights, markers, motion preferences and sticky positioning at 743/744px and 900/901px. With no bookable option, activate each enquiry link. Check the fragment offset against the shared header, wait for configured media to decode, and verify blank optional content and the existing form configuration for guest and signed-in visitors.
- Essential content must be legible before JavaScript enhancement. Never make reveal-animation opacity a loading dependency.
- For a scroll effect that changes text colour across a boundary, paint both states on a single semantic heading. Check the glyph positions and contrast at the moving boundary in both directions, at the reported width and on phones.
- Audit real card families together across public, account, agent and admin screens. Check a linked tile, a selectable option, a static information card and a form. Reuse the existing hit target and focus outline. Verify hover, keyboard, touch press, scroll and cancellation. Check selected styling after release. Do not give static cards button semantics or lift an input under the pointer. Exercise the booking and customer cases in `tests/browser/cashfree-settings.cjs` and the owner layout in `tests/browser/admin-navigation.cjs`. Switch from keyboard to touch, cancel the press and resume typing without changing focus.
- For layout feedback on a marked element, locate the owning markup and inspect computed padding, alignment, and size at the marked width and at the relevant breakpoints. Remove declarations that the cascade overrides. Check adjacent cards for equal heights, readable wraps, and stable action placement.
- For rails with mixed-size portraits, compare the rendered image edges before and after selection. Check the first and last profiles in both directions, keyboard, touch, no-script and reduced motion. At every selection, sort visible portraits by their measured left edge. Expect the next two profiles to the left in order of proximity on desktop, and the next one to the right on phones. Check wraparound and resize across 743/744px without losing selection. Compare the selected name, credentials, photo and consultation target with the same visible consultant. When replacing a placeholder, match the clinic’s individual source and save through the revision-checked editor, then compare non-photo fields and verify public image decoding. Leave unmatched records alone.
- Render programme cards, filters and category navigation from the same published owner-managed campaign records; do not show unavailable record counts as zero. Preserve detail and enquiry links.
- For homepage sequence or spacing changes, compare the full chapter order against `Design.md`. Measure the Programs heading against the first card, check the rail controls and the consultation link, and verify that direct and filtered URL fragments land below the sticky header.
- For count-up figures, render the final values and descriptive labels in PHP using the underlying list or published data. Keep animated digits hidden from assistive technology and supply identical static values for screen readers. Preserve an explicit minimum-count suffix while counting; clinic-reported historical reach is an optional owner setting, not an estimate from website accounts. Verify that the figures start at zero when scrolled into view, play once, and show the final values with reduced motion or without JavaScript.
- Use Nebo's own media and copy for the hero, program cards, and care-area imagery. Mark illustrative scenes clearly when a visitor could mistake them for the clinic. Never present generated people as named staff or claim unverified outcomes. Check clinic-approved copy and official campaign channels as well as the site catalogue before describing services. Treat screenshots and campaign previews as evidence unless the user identifies them as publication assets. When generating art for an existing offering, match the intended audience and setting. Keep verified service copy distinct from illustrative media. Label past events and direct future enquiries to an existing route.
- Keep public help guides in `content/blog/posts/*.md` with `category: help`. Render them through existing blog cards and article pages; `/docs` and `/help/{slug}` are compatibility redirects only. Public blog categories must match clinic topics in `content/blog/categories.yaml`.
- On Contact, verify that call and email are available in the first mobile view and the form anchor lands below the sticky header. Check the corporate subject guidance when the visitor changes subject, retained values after a verification error, the one-line verification controls on phones, and confirmation at the anchored form.
- Follow consultation links to the current five-step booking flow. A programme enquiry, a temporary hold, an appointment awaiting payment and a confirmed visit have different actions and copy. Keep legacy calls, messaging and wallet pricing out of scheduled visits.
- Validate with `php -l` for changed templates, `php tests/run.php`, and the active coding client's browser workflow for changed pages. Do not add a browser runtime or browser dependency to the application repository.

## Reference comparison and visual review

1. Identify the primary reference, its source, viewport, and visible state. Use a secondary reference when it clarifies a particular design principle such as action hierarchy or a phone crop. Record how each principle applies to Nebo's content and assets.
2. Before editing, record the priority content and action at each relevant fold. Compare the reference, Nebo baseline, and candidate at matched widths and equivalent landmarks. Include the hero-to-introduction transition, heading-to-first-card alignment, rail controls, and any scroll effect touched by the change. Check the static layout before evaluating motion.
3. Inspect computed gutters, section padding, media dimensions, readable line wraps, and control sizes. For touched media, confirm that images load and decode, the subject fits the adjacent copy, and the focal point and text contrast survive desktop and phone crops. Confirm that the media is approved for the role and identify illustrative scenes when visitors could mistake them for the clinic.
4. Attach matched screenshots and key computed measurements to the issue or PR. Record interaction and fallback results, including any unverified case. Keep reusable requirements in `Design.md` and this skill.

## Assigning section work and independent review

Give each section agent the route and section order, its own files or selectors,
the relevant reference and baseline screenshots, the viewport and scroll state,
and the behaviors and content to preserve. Ask for one result per section with
the observed problem, its evidence, the fix, and the Browser check that proves
the change. Keep shared styles, data changes, and issue writes under named ownership.

The implementing agent must self-review the integrated diff and rendered page.
Run a distinct gap pass against the original brief and reference states; optional
independent feedback is not a release gate. Look for missing sections, assets, interactions, and
unverified mobile or fallback states. Reproduce findings before fixing them or
updating an existing issue. Open a scoped issue when a confirmed finding needs
approved assets, content, or work outside the current change.

## Testing

Use [ChatGPT’s built-in Browser](../../../AGENTS.md#testing) (`@Browser`) for
manual checks at desktop, 375px, 390×844 and both sides of each affected
breakpoint. Inspect the current page before interacting. After following a
CTA or filling a field, verify the destination, displayed values and focus.
For shared navigation, test signed-in and guest states, enabled and disabled
module combinations, support open and closed, direct fragment links, and Back/Forward.
Check computed visibility and geometry, keyboard focus, touch targets, and native
fallbacks. If browser controls or data are unavailable, record the missing checks.
Run `./bapXcms ci` before review.

## Keeping this skill current

When work changes a layout contract or reveals a reusable UI check, update this skill and the affected part of `Design.md` in the same PR. Store one-off measurements and screenshots in the issue. Public pages are gated by `module_on()`; re-check affected conditional layouts with the module on and off.

- For shared page motion, use the existing stack observer on Home and the bounded site-motion observer on internal pages. Keep content readable before intersection, verify single entrance, reverse native scrolling, keyboard focus and reduced motion. Do not animate a whole page or add a scroll hijacker.
- Check `assets/site-motion.js` on Home, a signed-in screen and over a link. Verify Orbit, Halo and Minimal against the saved colour. Inspect the transform, ripple, hit target and idle cleanup. Switch to keyboard, drag, form fields, touch, reduced motion and forced colours. Test input type per event on hybrid devices. Verify the card switch works independently with the pointer on and off. Inspect the existing public and admin body attributes before adding a new source of settings.

- When the brief requests reference-level motion, use REA on exact saved reference sources and measure scroll positions at entry, midpoint, completion and reverse. Distinguish timed entrances from continuous effects. Keep a section/asset/control comparison ledger; do not use a passing class-name check as visual parity.

- For stronger reference fidelity, update the canonical visual contract and existing winning CSS rather than layering arbitrary effects over a mismatched composition. Match reference states and measurements; use a native JS interaction when CSS alone cannot express selection. Test hover, keyboard focus, touch, no-JS and reduced motion, using approved Nebo assets/content.

- Support must distinguish genuine model/tool responses, explicit application actions and provider failure. Verify actual native call correlation, scope, consent, and separate telephone/WhatsApp controls. Do not substitute prerecorded answers for unavailable inference.

- Rich-text rendering must use the shared element/attribute allowlist and safe URL validation; never pass raw owner HTML or arbitrary attributes into a public or admin preview. Preserve heading anchors, table alignment, code literals and safe images. Verify stored content and malformed input in an isolated browser.

### Support UI checks

Exercise fresh and restored multilingual replies in the Support panel. Verify
model attribution and source links. Reject legacy scripted history, preserve
separate ticket receipts, and verify that outages display only status and Retry.
Use tests/support-chat.test.cjs and tests/browser/a2ui-readonly.cjs.

Exercise both launchers, Escape focus return, a typed draft with a quick
question, Control or Command with Enter, and a plain Enter newline. Include
a short viewport with the composer visible, signed-out and customer views,
and disabled campaigns. Simulate rejected and malformed structured replies,
duplicate sources, archive failure, an unconfirmed ticket and retry with
the same request ID. Verify that an error restores the draft, closing the
panel never steals focus on completion, and a new chat clears consent.
After a provider error, retry the same question and check that it replaces
the failed turn. Switch quick questions after a failed suggestion, then edit
the draft and confirm another suggestion cannot replace the typed message.
Close the panel during a long reply. Reopening should show the first line
of the unread answer and preserve the reading position on later visits.
Use isolated responses for delivery tests. Keep live inference, ticket
acceptance and archive persistence separate from browser fixture evidence.

In Support, compare each directory topic with its signed-out public source.
Check disabled campaigns, invalid URLs, empty lists, delayed responses and
a failed AI request with a restored draft. Confirm directory reads carry no
cookies, referrer or chat text and do not send a chat or create a ticket.

For the primary menu, use the published SiteNavigationService projection
for both the drawer and Explore. Verify module changes, unpublished CMS
pages, missing team data, long grouped labels, keyboard drilldown and
native details with JavaScript disabled. An invalid publication must never
resurrect hidden links from defaults. Keep contact and account controls.
Run the navigation browser suite with phone only and both contact channels.
Check Tab exit, Escape focus, mutually exclusive disclosures without JavaScript
and the rendered width of the links above the consultation action. Verify
decorative arrows with a font that lacks diagonal arrow glyphs.

For Support handoff tests, intercept all external requests before opening
the panel. Verify exact approved topic text, stale and revoked destinations,
keyboard cancellation, draft preservation and no referrer. Never forward a
chat transcript or send a test message to a real WhatsApp contact.

Run `node tests/browser/support-sources.cjs` with the local browser
dependencies. Exercise fresh and restored replies with each combination of
Blog and Campaigns enabled. Include a menu that omits an enabled module.
Check citations, actions and automatic opening independently of reply text.

For Support or branding edits, render the reference host, an independent
host without a profile, a published profile with a private draft and a
site with custom topics in content/site/support-navigation.yaml. Check
guest, customer and owner destinations with modules off. Inspect the
page title, social metadata, icons and both manifests for inherited art.

### Artwork and palette fallback

Test an independent profile with present, missing and restored local artwork.
Check the header, drawer and icon and social tags. Verify primary action
contrast with both white and dark swatches on the contact form. Use
`tests/site-profile.test.cjs` and `tests/browser/appearance.cjs`.

### Customer account verification

Open the public menu as a guest, customer and owner. Follow each role's direct destination. Check Programs and Blog with and without JavaScript, resize across 743/744 with a branch open, and check focus after Back, Escape and backdrop dismissal.

Use `node tests/browser/cashfree-settings.cjs customer` for the isolated router.
Test sign-in, registration, recovery, reset, customer requests, installation,
empty and populated receipts, detail, invoice and another customer's denied
record. Exercise keyboard scrolling and print media, JavaScript on and off.
Compare the invoice supplier with the original purchase after a brand change.
Tab from the identifier to the password and operate each disclosure separately.
Check that values survive and no inert controls appear with JavaScript disabled.
Run `node tests/browser/cashfree-settings.cjs programme-auth` for return links
and native form submission. Target the submit button explicitly in the test.
Keep live credentials, customer data and provider requests out of fixtures.

### Public reading and enquiry checks

Run `node tests/browser/public-reading.cjs` against the synthetic PHP views.
Expand the service directory with Enter, follow a programme and return from
its enquiry to its overview. Check the current menu item, published fees,
an unpriced service, the Contact fee shortcut and a disabled module. Verify
that the phone outline clears the support launcher. Follow the image and
keyboard link on each service card. Check outline focus
beneath the header and verify the same content with scripts off. Exercise
known and unknown fee IDs, repeated programme forms, missing journal pages
with the module on and off, and the unavailable CMS page. Each code field
must refer to its own status. Keep no-script alternatives usable without
claiming delivery or skipping verification.
- Verify the public footer with three, one and zero configured networks. Check the visible icon size, accessible link name, keyboard focus, legal and contact access, and Back to top without scripts. Run `node tests/browser/public-reading.cjs`. For scroll-linked effects compare computed styles at the start, intermediate positions and after reversing. Recheck with reduced motion.
- Run `node tests/browser/team-showcase.cjs` for the Team selector and missing-image fallback. This suite also runs in the PR smoke group. Verify small team sizes as well as the six-profile navigation cycle.

For /book run the booking browser fixture through tests/browser/cashfree-settings.cjs. Check the configured fee, keyboard calendar, slot release and hold, review edits, payment state, calendar file, restart and signed-in intake. Check mobile step labels and elapsed time when switching tabs.
Switch between paid and unpaid services in one session, including Contact
deep links. Check the amount and terms immediately after each change, then
the review button and pending instructions. Paid visits must never display
the no-payment message. Use synthetic submissions for regression tests.
For an explicitly requested live checkout, use the approved test contact
and keep payment authorization with the payer. Verify the resulting status
and any requested inbox delivery separately.

Verify visible service FAQs with JavaScript disabled, booking on and off, and
the services module disabled. Keep discoverable links consistent with the
published page. Test opt-in, refusal, withdrawal, privacy signals and per-page
deduplication. Never pass programme paths or booking data to third-party tags.
