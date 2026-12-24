---
version: alpha
name: Nebo Wellness
description: Image-led editorial interface system for Nebo Lifestyle Clinic, its wellness campaigns, programs, and guidance content.
colors:
  primary: "#4472C4"
  on-primary: "#ffffff"
  primary-container: "#6b8dd6"
  on-primary-container: "#ffffff"
  secondary: "#70AD47"
  on-secondary: "#ffffff"
  secondary-container: "#8cc069"
  on-secondary-container: "#ffffff"
  tertiary: "#8cc069"
  on-tertiary: "#2f5aa0"
  tertiary-container: "#e7f2df"
  on-tertiary-container: "#3c6b2f"
  neutral: "#f7f9fa"
  neutral-variant: "#eef2f4"
  surface: "#f7f9fa"
  surface-container: "#edf3f6"
  outline: "#d7e1e6"
  outline-variant: "#e6ecef"
  ink: "#222222"
  ink-muted: "#5b6872"
  ink-soft: "#75838d"
  success: "#70AD47"
  warning: "#e8a317"
  error: "#d64045"
  info: "#4472C4"
typography:
  display:
    fontFamily: Inter
    fontSize: 4rem
    fontWeight: 300
    lineHeight: 1.05
  h2:
    fontFamily: Inter
    fontSize: 1.375rem
    fontWeight: 400
    lineHeight: 1.3
  body-md:
    fontFamily: Inter
    fontSize: 1rem
    fontWeight: 400
    lineHeight: 1.6
  body-sm:
    fontFamily: Inter
    fontSize: 0.875rem
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: Inter
    fontSize: 0.8rem
    fontWeight: 600
    lineHeight: 1.4
  accent-italic:
    fontFamily: Playfair Display
    fontSize: 1.05rem
    fontWeight: 600
rounded:
  xs: 4px
  sm: 8px
  md: 12px
  lg: 16px
  xl: 20px
  pill: 999px
spacing:
  2xs: 2px
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 32px
  2xl: 48px
  3xl: 64px
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.on-primary}"
    rounded: "{rounded.md}"
    padding: 16px 40px
    height: 52px
  button-primary-hover:
    backgroundColor: "{colors.primary-container}"
  button-secondary:
    backgroundColor: "{colors.secondary}"
    textColor: "{colors.on-secondary}"
    rounded: "{rounded.md}"
    height: 52px
  card-program:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.lg}"
    padding: 32px
  card-consultant:
    backgroundColor: "{colors.on-primary}"
    rounded: "{rounded.lg}"
  input:
    backgroundColor: "{colors.on-primary}"
    rounded: "{rounded.sm}"
    height: 48px
---

## Overview

Nebo Wellness is a naturopathy and functional medicine clinic platform. The primary customer journey is discover programs -> learn about consultants -> book consultation -> manage wellness journey. Blog content and health resources support that journey. This file is the canonical visual contract for public and admin UI. `assets/css/band.css` is the stylesheet for shared tokens, layout, component states, and public art direction. Public and admin layouts share this file and serve their Inter and Playfair Display fonts locally.

SHA Wellness is the primary reference for the homepage's editorial hierarchy, section transitions, and horizontal program and practitioner layouts. Use secondary references to evaluate individual principles such as the placement of a primary action, a phone crop, or the spacing between a heading and its cards. Apply those principles to Nebo's services, media, content, and controls. The frontend skill defines how to compare and verify the result.

Keep the existing PHP templates, routes, forms, and hosted MySQL-backed behavior. Design changes must not scaffold a second frontend.

## Colors

- **Primary blue (`#4472C4`)** is the shared action and navigation color. Use white on primary blue and the lighter blue container for its active state. The homepage hero and closing consultation actions use charcoal.
- **Secondary -- wellness green (`#70AD47`):** supporting accent, success states, nature/health emphasis, secondary CTAs. Represents natural healing and vitality.
- **Tertiary -- soft green (`#8cc069`):** tertiary accents, active underline, eyebrow labels, subtle dividers.
- **Surface (`#f7f9fa`) / surface-container (`#edf3f6`):** cool gray canvas and alternate-section background. White is reserved for cards, form surfaces, and deliberate image breaks.
- **Outline / outline-variant:** hairline borders only -- no heavy strokes.
- **Ink / ink-muted / ink-soft:** body text hierarchy from primary copy down to placeholders.
- Success uses green (#70AD47), warning, error, info are semantic exceptions for state communication.

## Typography

- Body: Inter (300-700) with system sans-serif fallbacks.
- Display headings: Inter, weight 300-400, with tight tracking for large editorial
  headings and predictable breakpoint sizes. Operational page headings may use 600.
- Use Playfair Display at 600 italic for short accents in editorial headings, eyebrows, and value-card titles. Use Inter for body text.
- Body copy: `14px`-`16px`, weight 400, line-height `1.45`-`1.6`.
- Labels/metadata: `12px`-`14px`, weight 500-600.
- Keep default letter spacing in body copy and controls. Large editorial headings may use tighter tracking. Reserve tracked uppercase for short metadata and compact header labels.

## Layout

- Spacing scale: `2, 4, 8, 16, 24, 32, 48, 64px`.
- The standard centered container caps at `1300px`. Wide layouts can use `1440px`. Homepage chapter containers can expand to `1720px`, including their gutters. Use the same content edge across chapters, with `20px` gutters on phones.
- `.section`: `64px` vertical padding by default. `.section--alt` uses `surface-container`; `.section--warm` uses the warmer `#edf3f6` for value sections.
- Responsive breakpoints: mobile below `744px` (one column, compact header, navigation in Menu), tablet `744-1128px` (reduced grid columns, same card geometry), desktop above `1128px` (centered container, `64px` section spacing).
- Text, buttons, images, and fixed controls must not overlap or reflow awkwardly as content length changes.
- Use explicit breakpoint sizes for controls and body text. Editorial headings may scale within bounded sizes. Check their wrap and the primary action on short mobile screens.
- On the homepage, keep the primary consultation action visible in the first viewport. Make the transition into the Foundation clear on the first scroll. Shop pages lead to products when enabled and account pages lead to the user's current task.
- Page sections are unframed full-width bands. Cards are reserved for repeated entities, forms, summaries, and genuinely bounded tools. Never place a card inside another decorative card.
- Desktop operational screens use compact density and stable columns. Mobile screens use one clear column with 16px page gutters and no horizontal scrolling.

## Elevation & Depth

Depth is used sparingly and tonally-first, the way Material 3 treats elevation: a surface reads as "raised" primarily because it's a different, lighter tone than the canvas (white card on warm surface), with a soft shadow as the secondary cue -- not a spotlight effect.

Four shadow steps exist (`--shadow-sm/md/lg/xl` in `band.css`), each with exactly one job:

| Step | Use |
|---|---|
| `sm` | Resting state for cards and inputs |
| `md` | Raised buttons and compact actions |
| `lg` | Active booking choices and linked panels |
| `xl` | Modals, drawers, popovers only |

Rules:
- Never stack two shadow steps on one element.
- Give hover, keyboard focus and press a clear visual response. Use a single shadow token for elevation. An accent edge can carry the feedback on flat or densely packed surfaces.
- Keep light effects local to an interaction. Keep text, icons and form controls legible throughout.

## Shapes

The radius scale expresses a calm, rounded-but-not-playful geometry:

| Token | Value | Use |
|---|---|---|
| `rounded.xs` | 4px | Chips, tags, small badges |
| `rounded.sm` | 8px | Buttons, inputs, standard controls (48px tall) |
| `rounded.md` | 8px | Repeated photo cards, product cards |
| `rounded.lg` | 8px | Feature cards, panels |
| `rounded.xl` | 8px | Hero panels and large media when a radius is needed |
| `rounded.pill` | 999px | Search bars, filter pills, status badges |

Shape should stay consistent within a component family -- don't mix `sm` and `lg` radii on sibling elements of the same card.

## Components

- **Header:** soft white, pinned to the viewport top, with a hairline bottom border and the complete client-supplied Nebo logo centered. The drawer repeats this logo as a home link; account/cart actions remain right aligned.
- **Home hero (editorial)** uses the Nebo veranda illustration with an Inter headline and a short Playfair italic accent. Use a charcoal reading surface and keep the consultation action prominent. Present Programs as a quieter text link. On phones, carry the artwork behind the heading with a scrim and retain the focal point. Use the client’s full specialty-led subheadline and two actions. Keep the complete composition still and readable with reduced motion.
- **Program rail** uses equal-height scroll-snap cards with subject-specific illustrations, duration, program name, factual description and a link to the programme overview. Inset the caption and arrow by at least 14px on each side, leaving the image full width. Show four complete cards at 1440px when unfiltered and part of the next card on phones. Each arrow has a minimum 44px target and advances one card plus the gap. Keep keyboard and touch navigation available. Use one short staggered entrance, image reveal and link emphasis. Reserve the card outline for keyboard focus. Hover and touch must leave the edges clear. Keep content specific to Nebo’s programs.
- **Therapy products:** published campaign pages are the public Products catalogue. The homepage gives the newest record a large image and session-request action, followed by two quieter older entries. The catalogue uses the same hierarchy for all published offerings. On phones the featured therapy comes first in a single column. Preserve existing campaign URLs. Drafts never have a public route or sitemap entry. A request does not confirm a session.
- **Proof points:** Display measured outcomes only when Nebo can substantiate the numbers and define the measurement period and source. Otherwise use concrete service details without invented percentages.
- **Team/Consultant rail.** Use photographs when supplied and typographic initials for
  homepage profiles with a missing or default photo. Keep names, credentials, a concise
  biography, and one consultation action visible in the active profile. Manage photos
  through Admin → Consultants and the media picker. Align the bottom of the selected
  profile and smaller previews.
- **Testimonial Cards:** Use the client-approved testimonial copy from the project source document. Present it as a quiet two-column quote grid with the supplied attribution; do not invent outcome claims or missing attribution details.
- **Section Dividers:** Use generous whitespace (`64px` - `96px`) between major sections. Alternate between canvas and `surface-container` backgrounds for visual rhythm, inspired by SHA's clean sectioning.
- **Content Cards:** More rounded (`12px-16px`) than the old design. Generous internal padding. Clear hierarchy with headings, body text, and CTAs.
- **Navigation:** the linked brand mark and name are the home control. Keep mobile page links in Menu. Show only configured Phone and WhatsApp channels. Keep 44px targets and fit each panel within the viewport, including phone-only installations. Group native header disclosures so opening one closes the others. The full-width fallback menu stacks its consultation action below the links. Tab can leave the contact panel and Escape returns focus to its trigger. Draw decorative arrows with CSS or inline SVG so a missing font glyph never replaces the icon. Keep fragment navigation current on load and history changes.
- **Floating support:** keep the support button clear of the device safe area and final page action. Keep its open panel clear of navigation.
- **Customer Support chat:** use a deep blue identity bar, a separate scrollable transcript and a compact composer with Send next to the message field. Keep suggested questions, clinic contact and the signed-in staff handoff available. The Support page launches the same panel and restores focus on close. Keep interactive targets at least 44px and keep the composer above the phone keyboard. On entry, group the published directory and suggested questions inside the scrollable conversation. During chat, keep both tools reachable from the composer without duplicating the controls. Always keep follow-up consent, its scope and team contact visible.
- **Editorial media:** every blog post uses one intentional 16:9 image for both its listing thumbnail and article hero. UI guides use a legible screenshot of the exact page, cropped around the relevant interface rather than a decorative stock image, and link the represented page below the article. In the Journal, give the lead image approximately half the card on desktop and place it above the text on phones. Give each entry one article link, with its category and date visible.
- **Buttons (`button-primary` / `button-secondary`):** `48px` minimum height, `8px` radius, no uppercase, no letter-spacing. Primary is solid blue with a darker-blue hover; hover moves from `shadow-md` to `shadow-lg` and lifts 2px, no more. Secondary is solid green with white text. Hover states never shift layout.
- **Forms:** white fields (`on-primary`), `8px` radius, `48px` height, clear labels, a single-value focus ring (`--shadow-focus`) -- no glow.
- **Contact and consultation enquiries:** introduce the page with a short editorial heading, labelled Nebo imagery, and links to the form, phone, WhatsApp and email. Use the confirmed clinic contact destinations; the direct actions remain available before the mobile image. Pair the form with open ruled clinic details on wide screens and put the details after the form on phones. Keep the form as the only elevated surface, with a visible keyboard focus outline. Preserve subject and practitioner prefill, field order, and verification. Keep success and error messages visible at the form after submission.
- **Search/filter:** one rounded (`pill`) search control, or a quiet grouped filter row. No nested cards for filters.
- **Product cards (`product-card`):** linked image/title, short description, price, Buy Now and one stateful cart control. Initially show Add to Cart; adding one unit replaces it in place with `− quantity +`. The number is the actual cart quantity. Each press updates the cart immediately; decrementing the final unit restores Add to Cart. Keep 44px targets, native form fallback, visible focus and disabled controls during requests. Do not show a separate Quantity row or redundant in-cart link.
- **Cart quantity:** provide `−` and `+` controls beside every product, update line totals and the cart count, and remove the line when decreased to zero. Repeated additions of the same product merge into one line. Distinguish selecting a quantity to add from editing the quantity already in the cart.
- **Consultant cards (`card-consultant`):** white, `8px` radius, face-forward portrait, name, speciality, language/experience metadata, review summary when present, and one clear profile/booking action. Every card uses equal media and content tracks so rows align.
- **Section rhythm** begins with the Foundation introduction, figures, vision, and pillars. Programs follow. Use the same Foundation, vision and pillars copy on About. Present Our Focus Areas as four care topics with links into the separate Programs catalogue. Use the [home motion score](#home-motion-score) for the later chapters, including the image-led care areas. On phones, keep each care principle's copy below its title. About pairs the story heading and consultation action with a labelled tropical-garden illustration. Keep the action before the image on phones.
- **Authentication:** login and registration are task pages, not marketing pages. Use a centered form surface, suppress the public footer, and keep the complete form visible on common mobile heights.
- **Product details:** keep the short introduction, feature bullets, detailed description, and labelled specification rows in separate readable sections. Admin-created products use the same fields and layout as existing products; never paste table markup into a plain-text description. Omit empty sections instead of fabricating claims.
- **Account:** use a persistent internal menu and one unframed content region. Orders, addresses, and installation are tasks, not promotional cards.

- **Admin:** optimize for scanning and repeated action: compact sidebar, clear tables, consistent forms, explicit save state, and no marketing-style hero composition.
- **Enterprise Agent:** fill the visible admin panel with the conversation. The transcript scrolls independently. Keep the composer centred at the bottom, including in short windows and when the software keyboard shrinks the viewport. Keep the sidebar independently scrollable and the no-script alternatives in normal flow. Offer editable task starters on entry and keep them accessible through the attachment palette during chat. Hide disabled module actions. Keep diagnostics and the private operator guide on Agent activity. Open the correct section on direct navigation. Protect unsaved text and drafts before clearing a conversation. New chat restores starters. Report recorded runs, error rate and p95 duration over 24 hours. Links open existing admin workflows. Agent summaries distinguish requests from confirmed bookings and exclude identities and form answers. Keep the start of each answer visible when tall record cards arrive. Preserve typing focus and provide a keyboard jump to the reply. Owners can collapse retrieved records, follow approved sources, and return to a saved text answer without replaying stale cards.
- **Admin platform guidance:** describe the product-led public journey consistently. Historical service records may remain owner-accessible, but integration help must not advertise retired public booking, text sessions, or direct calls.
- **Admin form sizing:** use zero-minimum grid tracks and shrinkable labels/controls. Long integration endpoints or credentials must stay within the field, never widen the page. Check 375px with populated fields without exposing their values in screenshots or reports.
- **Admin product preview:** render saved images and structured content through the existing product-detail layout. Clearly label the view as an admin-only preview, disable purchase controls, and provide Back to products. Hidden products remain absent from public listings and ordinary URLs; previews are uncached and not indexed.
- **Published directory in chat.** Both chats use one compact directory for public fees, team profiles and enabled programmes. The owner opens it from the existing composer. Keep the question, conversation and private work intact on return. Distinguish direct reads from AI responses. Show the price and the enquiry link before the field summary. A keyboard user should reach the link in one Tab after the form preview loads. Open public pages in a new tab so unsent text stays in place.
- **AI request status (both chat surfaces):** immediately show a keyboard-operable, collapsible Thinking… row and elapsed seconds while waiting. Expanded content reports request status only, never raw model reasoning or simulated stages. Use the shared white/blue component, 44px summary targets, tabular time digits, and an indeterminate progress control. Respect reduced motion, prevent duplicate submits, restore the composer on every completion path, and retain a collapsed Response ready or Request failed record beside the answer. Timing includes network/server time and must not imply model success or accuracy.
- **Waiting and loading:** only show a loading state while a real request is pending. Keep the user's submitted message visible; do not replace real catalog content with decorative skeletons. Errors and fallbacks must remain distinguishable from successful model responses in monitoring.
- **Value-proposition cards outside the homepage editorial chapters:** 4-column desktop / 2 tablet / 1 mobile, white card, warm icon circle, `accent-italic` heading, muted body and a stationary accent edge or icon response on hover and press.
- **Footer:** charcoal gray (`#2f3437`) field with white headings and links, soft white
  body text, direct clinic contact details, and verified Instagram, Facebook, and
  YouTube links. The credit reads “Developed with ♥️ by @bapxmediahub” and links to `https://mediahub.bapx.in/`. Avoid duplicate
  navigation and retired devotional routes.
- **Mail:** transactional email uses the full clinic name, cool-gray surfaces, white
  type on blue or charcoal headers, an 8px blue action, and “Owner notification” for
  admin-only mail. It must not describe Nebo as a store or use legacy colour names in
  customer-visible copy.
- **Scroll motion:** establish the complete static layout first. The Nebo home page
  lets the Foundation introduction cover the briefly pinned hero, then uses
  content-led sections in document order. Copy uses a quiet copy-in, not alternating sideways,
  scaling, bouncing, or looping effects. Play an entrance once. Keep hover,
  focus, pressed and selected states independent of that entrance.
  The important item moves first, total stagger stays below 500ms, and
  `prefers-reduced-motion` removes transforms and smooth scrolling. Never animate
  layout dimensions, loop ambient movement, or hide content when script execution
  fails.
- **Mouse feedback** is an optional enhancement to the native cursor. In
  Admin → Appearance, owners can preview Orbit (a ring and trailing accent),
  Halo (a soft circle) or Minimal (a small dot). Orbit follows brand colours
  by default. A custom pointer colour leaves the site palette intact.
  Preview edits only within the sample until the owner saves. Apply the
  saved preference to the site, customer accounts and admin. Keep admin motion
  shorter and quieter. Clear the effect on idle, keyboard input, editing,
  selection, dragging or leaving the window. Touch, pen, forced colours and
  reduced motion keep the native cursor alone. Never record pointer paths.
- **Card feedback** has its own Appearance switch. Preserve visible focus,
  selection and disabled states even when owners turn enhancements off.
  A link or choice can lift slightly, accent its edge or respond through its
  image. Show comparable feedback for keyboard focus and brief pressure
  feedback on touch. Release it on cancellation or scrolling. Keep forms,
  text, tables and controls stationary. Keep informational surfaces quiet
  and give them no extra tab stop, button role or click behaviour.
  Respect reduced motion with static cues. Retain the selected booking,
  portrait colours, carousel position and visible focus through every state.
- **Documents and guides:** Markdown-backed pages use the same warm canvas and a constrained reading column. The page header is centered and quiet; the content surface is white with a single soft border, 14px-20px radius, and `shadow-sm`. Use blue `h2` headings, muted body text at 1.6-1.7 line-height, generous section spacing, and green only for eyebrows, links, and small metadata. Documentation indexes use a two-column desktop grid and one-column mobile layout with clear titles, summaries, and a visible `Read guide` action. Do not render legal or customer documentation as long unstructured text or nested cards.

### Nebo editorial treatment

Use the Scroll Craft guidance by Nate Herk for composition and interaction states. The homepage takes visitors from arrival and orientation through program comparison and practitioner selection to a consultation. Let visitors compare programs through duration, title, and copy at a glance. Reserve the strongest selection change for the featured practitioner and their consultation link.

Use cool paper and deep blue ink across these surfaces. Blue remains the shared action color, with charcoal for the homepage hero and closing consultation actions. The public art-direction rules derive paper and rules from the configured primary palette where `color-mix()` is supported. Ink, action, and focus colors use fixed contrast-safe blues. Hairlines and spacing group related content. Give program titles more scale than their duration and description, and remove decorative numbers and gradient panels. Maintain a visible offset focus outline on rail controls and form fields. Without JavaScript, show native scroll and consultation links without enhanced arrow controls. Preserve the reduced-motion rules in `band.css`.

## Do's and Don'ts

- **Do** keep the canvas cool and light (`surface` / `surface-container`) and use white cards, inputs, and modals for focus.
- **Do** give actionable surfaces a clear response that settles quickly and stays aligned with the hit target.
- **Do** use `accent-italic` (Playfair Display) sparingly, as a decorative highlight.
- **Do** keep shape consistent per component family (see Shapes).
- **Do** use sentence case and default tracking for routine buttons and headings. Keep tracked uppercase for short metadata and compact header labels.
- **Don't** cover the reading surface with persistent lighting effects or stack shadow tiers.
- **Don't** introduce a second frontend, second routing scheme, or a component library that bypasses the existing PHP templates.
- **Don't** copy reference-product navigation labels or routes that don't exist in this app -- keep the real routes.
- **Don't** let hover/focus states shift layout or reflow siblings.
- **Don't** hide essential content behind entrance animations. Motion is optional enhancement and must never control legibility.
- **Don't** use decorative gradients, oversized pills, or large-radius containers to manufacture hierarchy. Use spacing, typography, borders, and real media.
- **Do** keep policy, legal, customer, and internal guide content in Markdown/YAML sources and render it through the shared document surface so copy changes do not require template rewrites.

## Installation identity

For service installations, use the published site identity in the introduction, About, contact links, journal, support, authentication and install screens. Display the site name in the header when a logo is absent. Keep a visible fallback at phone widths. Omit unavailable contact channels and empty image frames. The reference deployment owns the clinic artwork, testimonials, care topics, Workplace wellness section and developer credit. A missing logo, photo or profile on a different installation must never select reference content.

## Verification

- Check the affected flow in the built-in Browser before and after editing. Use 1440×1000, 375px wide, and both sides of any affected breakpoint. Check public pages at 390×844 as well. For the shared public layout check the homepage, a programme, a journal category, sign-in and authenticated account pages. Confirm retired shop and cart links stay absent.
- Confirm image crops, active navigation, focus states, card alignment, and visibility of essential content during reveals. Check that the page stays within the viewport, the primary action is visible on mobile, and the first scroll clearly leads to the next chapter.
- Use the fixed development customer created by `bapXcms dev:user`; its password must come from `BAPX_TEST_USER_PASSWORD` and must never be committed.
- Include applicable empty, populated, disabled-module, and error states. Check keyboard focus, touch targets, safe-area spacing, reduced motion, and core content and form fallbacks with JavaScript disabled. Use synthetic data. Redact credentials and personal data from evidence before attaching it to the issue. Identify any unrun checks. Run `./bapXcms ci` before review.

## Implementation Notes

- Define static tokens, responsive rules, and visual states in `assets/css/band.css`. Migrate existing rules from inline styles in cascade order, remove superseded rules, and verify computed styles in public and admin layouts. Keep server-configured palette values as validated CSS custom-property values.
- PHP supplies semantic markup, initial state, and native links and forms. JavaScript handles fragment state, cart updates, dialogs, and motion where browser behavior requires it. Reuse existing JavaScript assets or add a focused deferred script under `assets/`. Use CSS for breakpoint behavior and preserve the native path when enhancement is unavailable.
- Elevation tokens: `--shadow-sm/md/lg/xl` plus `--shadow-focus` for the single focus-ring definition.
- Motion: `--transition-spring` (a restrained expressive-motion curve, `cubic-bezier(0.34, 1.4, 0.64, 1)`) is available for button lifts. Use a short ease-out for card edges and remove travel under reduced motion.
- This file can be linted against the open spec with `npx @google/design.md lint Design.md` if you want machine validation of token references and section order.

## Promotion enquiry forms

When online booking is unavailable, each campaign has an on-page enquiry band with a charcoal surface, white copy,
clear field labels and a two-column editorial composition. At 375px it becomes a
single column. Admin controls form heading, introduction, submission button,
confirmation copy and phone/message visibility and required state. Name and email
remain required. Enquiries retain campaign attribution in the existing inbox.

## Team selection composition

Keep the clinic’s display order, names and credentials. Use the existing consultant
media picker for supplied portraits, including explicitly requested studio edits of
the same individual. Never invent a practitioner, likeness or registration detail.
Retain initials for empty and default photos. Keep portraits in site media and out
of the reusable source distribution.

On desktop, show the next two practitioners to the left of the featured 4:5
portrait, with the next practitioner closest to it. The first view reads 3, 2, 1
from left to right. Wrap in published order and align the portrait bottoms.
Show the selected name, speciality, credentials, optional registration,
biography and consultation link alongside it. Reserve space for the longest bio.
Below 1129px put the details beneath the images. Below 744px show the current
portrait on the left and the next one on the right. Give every photo button a
name and show preview names on desktop hover. Keep the navigation together.
Arrows and horizontal swipes cycle through the published profiles. Support direct
selection, arrow keys, Home and End. Without JavaScript keep all biographies
and their consultation links readable.

## Editorial scroll and hero handoff

Keep native scrolling and a short hero hold under the header so the charcoal
Foundation introduction arrives on the first scroll. The homepage order is hero,
Foundation, Programs, Team, client stories, scroll statement, care areas, clinic figures,
and the closing chapter. End that chapter with the resources split directly above
the footer. Show featured Services above the resource split when published campaigns
are available.

Set the statement as two deliberate lines in one accessible heading. The scroll
effect moves a shared boundary through the background and the ink while the text
stays in place. It reverses on upward scroll. Keyboard flow, reduced motion, forced
colours and unsupported browsers show the complete heading in normal ink on pale
paper. The statement adds no focus target.

### Home motion vocabulary

Use these terms consistently in product copy, implementation notes, and code review:

- **Arrival:** the hero at the start of the visit. It establishes the clinic and
  its primary action before the next chapter scrolls over it.
- **Act:** one meaningful visitor state in the home sequence. Nebo stages the hero handoff and lets later chapters flow in document order.
- **Copy-in:** a short upward entrance triggered once as a chapter enters view.
  Essential copy remains opaque and ends in a still composition.
- **Content composition:** the complete group of heading, media, supporting copy, and
  action within an act. Center the hero copy within its stage and let later
  compositions follow the content and reading order.
- **Selection rail:** the horizontal program or practitioner control. Arrow actions
  advance exactly one item. The rail never auto-advances.
- **Featured profile.** The selected practitioner card is larger than the previews.
  Previews retain the practitioner name while the biography and
  action live in the separate detail column.
- **Handoff:** a useful, explicit movement from a selected program or practitioner to
  a consultation action. It must arise from a user selection, not an automatic prompt
  or a generic quiz.
- **Resolve:** the final consultation act and the full footer act. Both are calm,
  complete end states rather than banners floating in empty space.
- **Motion brief:** the written statement of audience, journey, intent, feeling curve,
  peak, visitor action, owned assets, content priority, visual world, and accessibility
  constraints before a new scroll sequence is built. Identify a self-authored brief.
- **Feeling curve:** the planned emotional sequence of arrival, grounding, clarity,
  confidence, trust, evidence, and resolve. It guides emphasis; it is not text that
  appears on the site. Give each act a distinct emotion and on-screen cause; document
  any reason for repeating a feeling across adjacent acts.
- **Grammar:** the reusable structural rule for a page, including navigation, sequence,
  ending, and explicit bans. Nebo home uses its own editorial scroll rhythm
  because the product requires persistent navigation.
- **Device:** one restrained scroll mechanism, such as a copy-in, media crop, selection
  rail, or sticky stack. Use only the devices needed by the story; the clinic brief
  overrides a cinematic four-device quota.
- **Signature move:** one Nebo-specific, purposeful interaction that connects a real
  user choice to the next step. It must be designed and tested before it is added.
- **Fingerprint:** the combination of hierarchy, type, colour, motion, and interaction
  that makes the implementation recognisably Nebo rather than a cloned reference.
- **Motion score:** the act-by-act table of feeling, visitor learning, device, pacing,
  and purpose. It is reviewed for hierarchy, continuity, restraint, accessibility, and
  cross-device behaviour before a motion change is approved.

The vocabulary is a Nebo-specific adaptation of the Scroll Craft method, not a copied
vendor page or a requirement to use its engine. Keep the sticky white navigation as a
product requirement. It is deliberately above the editorial stack and its measured
height defines their safe top offset.

### Scroll Craft planning terms

Use the following source-method terms when they clarify the work. They are planning
and review language, not permission to import a vendor runtime or copy another site's
visual system.

- **Journey:** the ordered shifts in what a visitor understands. An act that produces
  neither a new understanding nor a new feeling is removed rather than animated.
- **Peak:** the single memorable contrast moment. Nebo's peak is the selected
  practitioner becoming the featured portrait and revealing a direct consultation
  handoff; it is preceded by quieter programme choice.
- **World:** the genuine visual material and art direction used by an act. Nebo uses
  supplied clinic photography, portraits, and its blue/green identity; generated clay,
  low-poly scenes, fabricated outcomes, and generic wellness imagery are prohibited.
- **Layer contract:** a written account of the necessary visual planes, their depth,
  movement, and copy-safe area. Only add a plane when genuine source media supports
  it; never duplicate a subject merely to imitate parallax.
- **Anchor:** the intended copy or focal-media placement in an act. Re-anchor mobile
  deliberately; do not uniformly shrink desktop composition.
- **Cue:** semantic, selectable heading, copy, or action that remains readable at
  every supported scroll position. A cue never relies on a timed opacity state.
- **Close pattern:** the way the final act resolves. Nebo resolves through one
  consultation action and the complete charcoal footer, never an empty fade-out.
- **Feel check:** a cold scroll with one felt word recorded for each act, compared to
  the planned feeling curve before approval.
- **Fingerprint gate:** compare grammar, navigation, hero/world treatment, act
  sequence, close pattern, and signature move against relevant prior work. Change the
  plan when it feels derivative; do not rename a pattern to pass the gate.

### Home motion score

- **Arrival.** Set the hero in Inter 300 with a short Playfair italic accent. The image settles behind the headline, the headline and supporting copy rise in sequence, and the actions fade in place. In browsers with scroll-driven animation support, dim the outgoing artwork as the Foundation enters. The actions remain available throughout.
- **Foundation.** Pair the clinic introduction with a two-by-two ruled proof grid: optional owner-confirmed historical customer minimum (with +), published program pathways, four displayed focus areas, and visible practitioners. Omit unavailable record counts rather than showing zero. Use original decorative line icons and one count-up per figure as it enters view; keep the suffix visible during animation and in the accessible final value. Vision and three shared icon-led pillars follow, aligned to the same columns; stack on narrow screens. About reuses these pillar icons.
- **Programs.** Align the first image with the heading and use distinct artwork for each program.
  Give copy 16px desktop and 12px phone insets. Keep filters and arrows on one row.
  On phones, let the filters scroll independently while the arrow controls remain visible
  and at least 44px. Use 32px desktop and 16px phone gaps.
- **Team.** The selected profile grows relative to named previews, then the biography
  updates beside it. This is the signature move: the practitioner's consultation link
  opens an enquiry with their name in the editable message. The same link works in
  each profile without JavaScript.
- **Stories.** Place attributed quotes on a dark surface beside an illustrative scene. On phones, the image precedes the quotes. The scroll statement follows the stories.
- **Care areas and clinic figures.** Use a large photographic lead and three supporting entries on wide screens. Keep each heading, description, and filtered program link together. Stack them in the same reading order on phones. Follow the care entries with a workplace-wellness section for corporate teams. Show Office yoga and Sound healing workshops in equal columns with 3:2 illustrative images. Stack them in reading order below 744px. Link to the clinic’s published campaigns and preselect Corporate Wellness in the existing enquiry form. Follow with labelled counts for practitioner profiles, consultation steps, and featured services when present.
- **Resolve.** Show the consultation invitation, then pair a short list of clinic resources with an illustrative image directly above the charcoal footer. On phones the footer stays in normal flow so contact and legal links are fully visible.

### Home motion quality gate

- Start with semantic PHP content that is readable with JavaScript and CSS motion
  disabled. Enhancement may add classes, never remove information.
- Use scroll-linked opacity and transforms for artwork. The statement clips its
  ink gradient to one heading. Keep layout dimensions and grid tracks steady during scroll.
- Use one directional copy-in per act. Do not alternate card directions simply to
  create movement, and do not add decorative scroll counters, fake progress, or
  autoplaying rails.
- Count up from zero once for labelled figures based on Nebo's own lists. Leave the
  final values readable with JavaScript off or reduced motion on. Keep an identical
  static number available to screen readers throughout the animation.
- Keep every horizontal card's text in its own card with `min-width: 0`, wrapping and
  clipping of decorative art only. Copy, labels, controls, and touch targets must not
  be clipped.
- Respect reduced motion by disabling the sticky stack and all entrance transforms.
  Keyboard, touch, arrows, and manual horizontal scrolling must continue to work.
- Verify the whole sequence at desktop and 375px: header stays sticky, the statement sweeps in both directions, one arrow click changes one rail item, the featured
  portrait remains distinct, no text overflows, and the footer becomes the final layer.
- Run the feel check after visual verification. Confirm that the selected portrait is
  the one engineered peak, the quieter programs act precedes it, and the resolve holds
  as a complete end state rather than trailing into unused page space.


## Sticky navigation and portrait alignment

- **Menu:** align the close control and logo with the closed header. Use a compact primary pane with a separate panel for program filters and blog topics on desktop. On phones the second level slides in from the right, with Back above its links. Keep consultation visible below both levels. Use native disclosures when JavaScript is unavailable.

The homepage hero holds for a short handoff. The hold is shorter on phones and absent with
reduced motion. The measured header reserves space for anchors. Later sections
remain in document flow and the opaque header stays above the content.
Team preview portraits align with the foot of the featured portrait. The biography
starts at the top of the rail. Preserve face framing and show the full selected name in the biography on every screen.

Later sections size to their content, with separate vertical padding at each
breakpoint. Desktop program artwork and portraits retain their own responsive
geometry. Let sections expand for longer text or phone layouts. Section boundaries contain decorative
motion, while horizontal rails keep their own scrolling region.

The final consultation card uses a generous editorial heading, one clear request
button and three concise next-step explanations. The shared charcoal footer closes the desktop stack. On phones and without JavaScript, it stays in normal flow. The footer retains its navigation, social, contact, and legal links.

### Therapy campaign detail

Lead with the published title, summary and media. Place the primary action
before the image on phones. When a schedule and bookable consultation are
published, link straight to `/book` from the introduction, next steps and closing
band. On phones combine the steps with the closing action. The summary explains
how to compare consultations, choose a time and confirm. Only the central
booking flow can reserve a time. Show the programme price separately from
consultation fees. Keep the old enquiry fragment as a destination for saved links.

Use bold headings, outlined checks for points and distinct numbered markers for
ordered steps. Guide the eye down the next steps with a fine connecting rule.
Keep content readable without scripts and respect reduced motion. Pin the
steps only when the screen has space beside the article and below the header.

When scheduling is unavailable, keep the configured enquiry links and labelled
form, its field order, privacy guidance and receipt. Honour a pending response
if the schedule changes during submission.
Online payment defaults to off for each programme. When enabled, show the
INR price beside the programme details and repeat it by the enquiry form.
Explain that guests can enquire, signed-in customers can pay after approval,
and submitting an enquiry takes no payment. Keep payment prompts and prices
out of enquiry-only programmes. The editor shows the price range and preview
when payment is enabled and clears the saved fee when disabled.

The Services index opens each program at its overview. Its latest published
program leads in a wide feature, followed by smaller program cards below. Use
the configured campaign image when supplied, with subject-specific Nebo artwork
for programs that still use the legacy shared image.

When multiple services are published, put a native service directory before
the cards. Keep the availability link usable when the directory is closed.
Show the configured duration and enabled programme fee beside the matching
service. Keep consultation fees separate and link to them from Contact when
published. On phones, wrap the programme outline into rows, allow space for
Support and link back to the overview from the enquiry form. Reading outlines
follow the page title. Highlight the current destination in the menu.

### Scheduled consultations

When booking is enabled and a service is published and bookable, link to /book from the header, service directory, programme pages, team, About and article invitations. Contact fee cards link to the matching service on /book. Keep unrelated contact and support actions available. Keep general enquiries and programme approval independent. Use five stages with one current heading, completed check marks and an explicit Back action. Give each option a fee, duration and list of inclusions. Keep the calendar alongside available starts on wide screens and stack them on phones. Show the clinic time zone and a server-backed countdown throughout details and review. Show a booking reference, calendar download, arrival guidance and private intake link only after confirmation. Never present a pending or late payment as confirmed.

The consultation catalogue controls payment separately for each service. Link
to it from Cashfree settings even when Campaign Pages is disabled. Show the
selected fee and payment requirement together. Paid visits proceed to payment
at review. Only visits with payment switched off may show the no-payment
message and direct confirmation action.

### Mobile homepage reading order

At widths below 744px, use a shorter hero hold and allow the statement to wrap
without reducing its readable area. Later chapters grow with their content.
Without JavaScript, with reduced motion, or during keyboard navigation, the
hero scrolls in normal flow. Programs uses a stationary anchor so the menu can jump there from below the chapter. Use a two-column grid for labelled figures, stack the care and resource imagery, and keep compact therapy and testimonial cards. Use a two-column footer for Clinic and Explore. The menu keeps Programs and Blog reachable. Footer contact and legal links stay above the cart and Support controls.

### Homepage hero, services and footer

Use the illustrative veranda as a wide backdrop on desktop and carry it behind the heading on phones. Frame the crop around the people and keep the headline and actions readable over the charcoal scrim. The optional Services block places the featured image on the left and additional image-led service cards on the right at desktop widths. On phones the feature comes first and the additional cards can be swiped or reached with arrows. Keep the campaign links and the section anchor. The charcoal footer begins with a contact action and groups clinic, reading, and contact links, with legal links last.


### Shared page and workspace motion
- Extend the native homepage chapter observer for individual proof figures, pillars, focus cards, workplace galleries and resource links. Keep the existing reversible statement and practitioner selection. Do not add scroll hijacking, automatic rail playback or an external animation runtime.
- Public internal pages use one bounded intersection observer on semantic headings, media and selected editorial cards. Entries remain readable before observation; apply short individual translate/opacity entrance only after intersection. The authenticated workspace uses much shorter, smaller movement, never animating values, input controls or table rows.
- Primary menu uses consistent labelled line icons, a left slide with staggered entry, a distinct mobile secondary/return panel and the existing native dialog focus/close contract. Admin group openings and mobile sidebar have a brief entrance; hidden and expanded semantics change immediately. No motion under reduced motion or while focus is within animated content.


### Reference-driven scroll choreography
- Use the saved SHA evidence ledger in [docs/sha-motion-comparison.md](docs/sha-motion-comparison.md) for effect selection, not source copying. Timed arrival is distinct from scroll-driven progress.
- On supported browsers, use native view timelines for reversible image masks on programme/journal/stories/workplace/resource media and exit-linked depth on already-visible Contact/About/programme hero images; the outer frame, labels, buttons, and text do not clip or move. On photo-overlay cards use focal depth rather than a mask, so their contrast layer stays intact. Never mask real practitioner faces or data.
- Keep a single semantic statement with a reversible boundary and a bounded hero hold. Do not add a 300% pinned location sequence for a single clinic, autoplay galleries, or vendor scroll wrappers.
- Programme detail contents use owner-authored section headings for native jump links; omit for sparse content. Reduced motion disables visual effects, not the outline. Preserve admin editable text, forms and existing destinations.


### Reference composition acceptance
When the owner requests SHA-level composition, compare the same visible landmark and interaction state at the same viewport, including first-fold geometry, media-to-copy proportions, control placement, filter and selected states. Prefer measured composition over older rounded-card defaults. Public programme filters use flat labelled rectangular controls; desktop fine-pointer programme covers use original care-category line art that crossfades to the owner-managed photo on hover or keyboard focus. Touch and reduced-motion users see the actual photo and an icon. Use distinct decorative line art for gut restoration, metabolic reset, preconception, maternal care and lifestyle. Preconception and maternal care share the fertility filter and palette. The practitioner display uses a clean three-tile stage and real selection indicators below it, with named buttons and no autoplay. Retain Nebo logo, accurate clinical copy, fixed header and source records. Internal pages use the same editorial type and action geometry without sacrificing form usability.

### Clinic CRM and contact channels
The owner inbox presents ticket queue, conversation and private note composer, plus related customer context. Mobile stacks regions in reading order. Session archives offer owner-only JSON downloads and observed execution steps. Public support shows actual inference or explicit failure. Telephone and WhatsApp are independently editable, separately labelled controls.

### Consultation catalogue
Contact shows ordered published fee cards in a two-column ruled editorial section, one column on phones. Display currency, amount, duration, description and approved inclusions with accessible enquiry actions. Drafts and unavailable prices are never displayed as current. Keep enquiry separate from payment and confirmed scheduling.

### Agent result surfaces

A conversational reply carries the model that completed it. Keep attribution
outside the model text, using a neutral label for private model identifiers.
Display failures with retry controls and no AI avatar or substitute reply.
Ticket receipts and manual forms are application actions. Restore only verified
model replies to chat history. Preserve the language and script of the answer.

Both chat agents use the same restrained read-only result cards from observed
native tools. Cards have a clear source label, a compact heading, plain-text
content and tabular numeric values. Structured owner replies take the available
conversation width; on small screens stack the bot marker above the full-width
bubble. Never render model HTML, add horizontal scrolling to ordinary result
text, hide the existing answer, or use visual styling to imply that an enquiry
is a confirmed appointment. Use the shared catalog and verify both real chat
templates at desktop and narrow mobile widths with malformed-surface fallback.
Keep the answer and source links outside the expanded Retrieved records
disclosure. Its summary has a visible focus indicator and a minimum 44px
target. Collapsing records must never send a request. An incomplete owner
answer keeps Retry available without replacing a new draft in the composer.

### Owner workspace

Use the published admin name in the shared header. Keep long names inside
the navigation and leave the menu control reachable at phone widths.
Place Dashboard and Enterprise Agent first. Agent activity groups analytics,
recent runs, the operator guide and saved sessions. Enquiries groups customers,
contacts, support tickets and therapy requests. Communications contains email. Services
contains consultants and sessions, while Analytics contains the reporting
tools. Group pages, blog, campaign pages and media under Content. Keep
site identity and artwork in Appearance, and integrations in Settings.

Lead the owner dashboard with confirmed bookings, new enquiries, tickets and
site views. Compare selected periods separately from all-date follow-up queues.
Link counts to the corresponding records. Reserve agent attribution for recorded
outcomes such as support handoffs and generated blog drafts. Keep provider
diagnostics on Agent activity. Distinguish unavailable data from a count of zero.

The 7 and 30 day dashboard separates daily opt-in site views from the
selected GA4 web property. Show the source, time zone and report status.
Pair charts with accessible daily values. On small screens keep the campaign
name above its labelled counts. Only a linked enquiry counts as an enquiry.
Keep the Google consent action separate from customer sign-in.

Offer visitors equal choices to allow or decline first-party totals. Keep
external analytics optional and separate from advertising. Service FAQs
are visible HTML, with questions as headings and links to available actions.
Keep published summaries, durations and programme fees consistent with the
visible page. Consultation fees belong on the booking page.

The navy sidebar uses labelled line icons, a teal current marker and native
disclosures. Open the current section on entry, with one current destination
based on the exact path. A query string or a shortcut to a section must never
create a second current marker. The finder mirrors enabled destinations.
On phones, keep the header edge to edge and inset page content once. The
drawer preserves keyboard access when it opens, closes or crosses 768px.

Use sentence case for form labels and table headings. Shared controls have
a clear keyboard outline, dark ink on white for secondary actions, and white
on navy for primary actions. Aim for 44px targets and keep table overflow
inside the table region. Disabled controls and errors must remain legible.
Preserve the public theme independently of the owner workspace.

In Media,
distinguish library assets, referenced uploads and archived files.
Link only to enabled editors and keep confirmation beside the action.

Media selection stays visible for bundled and referenced images. Use a
protected label and explain why deletion is unavailable. Keep link copying
independent of confirmed deletion. The archive is the recovery path.

## Support page and conversation

Keep the team contact link usable without JavaScript. Show chat launchers
only after their dependencies load. Use a short heading and grouped topic
links, with a single column on narrow screens. The conversation distinguishes
the visitor, assistant, application actions and failures. Give retrieved
records a readable surface with wrapping sources. Keep save consent beside
the sharing explanation and show the recorded archive result separately
from ticket delivery. Enter adds a line. Control or Command with Enter sends
the question. Escape returns focus to the launcher.

### Support during provider outages

Keep the automated assistant and the published directory distinct. Display
the directory in the conversation area so it can scroll independently of
the composer. A visitor can inspect published programmes, fees or team
profiles before asking a question and after a failed request. Give the
selected topic an expanded state, keep source links visible, and preserve
drafts when switching topics. Only label a message Retry when the identical
failed question can be resubmitted. Never replace a user edit with a starter.

### Support contact review

Keep the chat draft intact while reviewing a separate WhatsApp topic.
Display the exact neutral message before leaving the site. Provide an
explicit Open WhatsApp control, Cancel, keyboard focus return and a
contact link if verification fails. In landscape, give the review priority
over the transcript and preserve 44 px action targets. The public channel
list remains available independently of the chat setting.

### Programme overview and FAQs

The programme body stays full width. Optional text and FAQ rows follow in
reading order. Each row exposes its visibility and position, with labelled
move and remove buttons. Offer undo for the last removal and keep the
preview close to the editor. The rendered overview uses the public heading
hierarchy, lists and keyboard-operable FAQ disclosures. Enquiry form preview
and price controls stay separate from editing programme information.

### Editable primary navigation

The main drawer and footer Explore list share the published menu order.
Group adjacent destinations in a single native disclosure. Programs and
Blog retain their data-driven submenus. Long labels wrap within the panel
and focus returns to the opening control. The footer is a flat list of
visible opt-in links. Keep contact, identity, account and legal controls
independent. An unavailable menu should explain the failure and leave
contact actions usable.

The Site profile editor pairs a numbered link list with published and
saved draft previews. Collapse to one column at 1080 px and stack label
and group inputs at 580 px. Keep reorder actions keyboard accessible with
44 px targets. Checkbox dimensions stay constant when focus changes.

In admin forms, return the save result near the section heading when the
redirect targets a section. Render escaped text as a status or an alert.
When the toast script loads it replaces that message with a single
dismissible notification. Never depend on a script to reveal errors.

### Page editing and media choice

Keep the permanent address prefix visible and separate from the editable
slug. Suggest it from the title until the owner types their own address.
Keep the current page marked in the list. The image chooser belongs to the
active section, with filename search, labelled thumbnails, a visible
selection, and a cancel action. The saved preview changes only after a
successful save. Preserve the image description for review on replacement.
A keyboard user can dismiss the chooser with Escape and return to the
trigger. Keep path entry available when scripts or media listing fail.

### Shared programme enquiries

When booking is available, show a labelled booking link for each published programme embed and a noninteractive description in the editor. Otherwise, give every embedded form its own labelled controls and a clear link to the
programme. Keep the fee, sign-in guidance and privacy statement alongside
the fields. Show the currency code with programme fees so the amount is legible
even when device fonts lack the rupee glyph. Stack the introduction above the form on narrow screens.
The saved owner preview lists labels, required status, choices and fees
without interactive inputs. Preserve an unavailable selection until the
owner replaces or hides it. Visitors get a neutral contact link.

### Support topics on independent sites

When no topics are configured, lead with a direct contact option. Show
available service links and account actions for the current visitor.
Allow long business names, contact addresses and topic labels to wrap
inside the cards. Keep empty groups out of the keyboard sequence.

## Cashfree in owner settings

Show the saved checkout environment and both credential states above the
replacement fields. Text conveys the state without relying on colour or icons.
Keep connection checks beside the saved pair. On small screens the three
states stack in reading order. Private values never appear in the markup.

Show the last Cashfree result and local check time beside the matching
environment. Replacing the saved settings invalidates the old result.
Distinguish unavailable storage, an unchecked pair and a rejected pair.
Keep credential inputs empty. Use eight dots as a fixed placeholder for a
saved value with a readable saved label, and “Not configured” for a missing
value. Blank credentials and measurement or reporting identifiers keep
their saved values. A stale form must prompt the operator to reload.
Show a separate confirmation when removals are selected and reset it
whenever the selection changes or the browser restores the page.

Group model rotation with the AI connection. Label the failure limit and
cooldown in seconds. Show the next eligible model and consecutive failures
for Enterprise and Support separately, with a shared UTC expiry for each
paused model. Explain when a request and its tool results can reach OpenRouter.
Keep the third key write-only and identify a server environment override.

In Enterprise Agent, open Secure setup inside the conversation. Keep the
composer accessible while the card scrolls. Show each integration's missing
fields, instructions, official provider links where known and a settings
link. Credential entry belongs in the private form, outside the message
composer. The owner can open it even before connecting an AI provider.

## Brand appearance and initial setup

On a new installation, Site Profile links the owner to Site Modules only
after an empty settings read. Keep feedback and the return action beside
the module switches. Make each switch label a 44 px target.

Display logo and browser icon previews beside their file controls. Stack them
on narrow screens. Label every swatch and show the selected hex value, text
and link contrast and sample action against the chosen background. Keep
the colour reset separate from the artwork save. Palette-backed primary
buttons use a foreground with at least 4.5:1 contrast. If custom artwork
is missing, preserve a readable home link and omit unavailable metadata.

## Owner page navigation

Keep each workspace’s existing hierarchy. Pair the breadcrumb with compact, named
links to its sections and related tasks. In-page links must point to visible,
focusable sections. Record selection opens the corresponding detail or editor
and preserves the search when returning to the list. Keep post-save feedback
visible. On narrow screens let links wrap and keep their targets at least 44px
high. Paginate long email and session lists after filtering the loaded records.
Keep all rows available when scripts are off.

### Owner form sections

Use a native section picker on narrow screens and a list of links on wide
screens. Keep an entire form in the document when switching sections.
Show which groups share a save action and bring an invalid control into
view before the browser focuses it. Cashfree, mail tests and AI diagnostics
have independent actions. Keep alerts and diagnostic results visible.
Without scripts, native links still reach the complete forms.

## Customer and sign-in pages

Use the published palette for account artwork and controls. Keep the illustration
decorative and reserve the phone registration screen for the form. Put password
recovery beside the password label while keeping the tab order from identifier
to password. Offer a separate show and hide control for each password field
when scripts are available. Conceal revealed values when the page is hidden.

Keep sign-in, registration, recovery and reset feedback next to the page until
navigation. Customers must be able to read their request and amount before
entering a payment phone number. Label every control and provide a direct way
back from checkout. Use descriptive page titles without personal or receipt data.

Offer a printable payment receipt only to the customer whose recorded capture
matches the order. Distinguish test payments and outstanding scheduling from
a confirmed appointment. Show the amount in INR with paise, the provider, and
at most the last four reference digits. Omit clinical details and full gateway
identifiers from the screen and printout. Pending customers can check status
or resume the same order without starting a second payment.

The global menu gives guests Login, customers Therapy requests and administrators Dashboard. Link directly to the destination for that role. Keep Logout available to signed-in users and preserve old dashboard URLs for bookmarks. The account menu holds Past receipts and Install App.

Keep account navigation visible on phones. Stack receipt fields with their labels
so invoice actions remain in view. Keep tax columns together in a named,
keyboard-scrollable region and print the original supplier details. The account
shows historical records without offering new retail purchases.

## Reading, discovery and enquiries

Describe a consultation enquiry as a request. On the catalogue, one image,
heading and action lead to one service detail link. Keep genuinely different
home page actions separate. In the contact form, show the selected fee only
from the published catalogue and retain any restored answers.

Long articles, legal documents, assistant information and authored pages can
offer a concise native outline. Keep existing heading IDs and the full text
available without JavaScript. When verification needs scripts, explain the
contact alternative. Offer a recovery link on missing and unavailable pages.

### Signing in from an enquiry

Keep the selected programme visible as a link above the sign-in and registration
forms. Return customers to its canonical enquiry section after authentication.
Use ordinary links and form submissions so the journey works without scripts.
Keep customer answers and payment information out of navigation URLs.

### Consultation and programme prices

Use the published three-letter currency code with the amount in Contact cards,
selected fees, page sections and owner summaries. Keep the selected amount on
one line. Programme prices use INR. A consultation selection starts an enquiry
and makes no charge. An enquiry-only programme has no visible payment price.

### Media Library and image selection

Show search, source and folder filters before the image grid. Keep upload
available without pushing browsing below a full form. Each thumbnail has
a labelled selection control and preview. Show paths, dates and usage in
Details. Selection counts and confirmation stay within reach on a phone.
Changing selection resets confirmation. Clear hidden selections when filtering.
Show the reason an upload is protected. Removing a site image hides it from
the library and pickers while the file stays at its public address. Offer
Restore in the archive. Only offer compatible images in content editors.

### Enterprise reporting

Keep Reports beside New chat and the published directory beside the composer.
The private dialog should state the time range, distinguish enquiries from
appointments and show a direct link to the source. Clear the old figures when
refreshing. Closing the dialog preserves the draft and returns keyboard focus
to Reports. A failed read must never appear as a count of zero.

### Public navigation, reading and contact

Use the site's serif type for public introductions and chapter titles, keeping
forms, prices and navigation in the interface font. Give the main enquiry action
strong contrast against photography. Pair recognizable social symbols with
accessible names and visible keyboard focus. Show only configured channels.
Keep telephone numbers, email and address readable next to their icons. Keep
the contact action and Back to top reachable without scripts.

The hero photograph recedes as the next section enters. Footer typography and
its divider settle into place as they enter the viewport. On long documents,
articles and programmes a fine line beneath the header tracks page progress.
These are optional native scroll effects. They must reverse with scroll, respect
reduced motion and leave content, focus and navigation usable without animation.

### Agent messages and Team selection

Reserve the AI avatar and reply styling for completed model text. Give retry, private records, reports and workflow confirmations their own accessible status or result area. The operator guide stays inside Agent activity. Visitors find chat help in the Help blog.

The enhanced Team rail follows the saved practitioner display order. Only the selected portrait appears in colour. Match the pressed control, profile and pagination on keyboard, touch and pointer changes. Keep all portraits in colour in the static reading layout and skip the transition with reduced motion.
