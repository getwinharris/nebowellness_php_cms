---
type: doc
title: Admin Guide
description: Manage services, campaigns, published content, enquiries and integrations.
category: docs
---
# Admin Guide

Use the dashboard to manage practitioner profiles, campaign landing pages, consultation requests, support conversations, integration settings, media and published content.

Public visitors send consultation enquiries through the contact form. Practitioner profiles, credentials, optional professional registration numbers, visibility, display order and images are editable under Consultants. Leave the registration field blank if no approved number is supplied; clearing it removes it from the public profile. Only visible MySQL profiles appear on the homepage. An intentionally empty visible collection hides the Team section; no named hardcoded practitioner is substituted. Historical appointment records remain under Sessions, and Consultation Analytics summarizes those retained records.

## Create a page

1. In **Pages**, enter the page title and review the suggested address.
   Use lowercase letters, digits and single hyphens. The address stays
   permanent. Choose **Create draft**.
2. Add **Image and text**, then **Choose image**. Search by filename or
   browse the thumbnails. Choose an image to update that section only.
   **Cancel** or Escape leaves the previous choice intact. Review the image
   description each time you change the photo.
3. For a new image, open **Manage images** in a separate tab. Save the page
   draft before reloading to see the upload. Without JavaScript, use the
   image path field and select a suggestion or paste the local image path.
4. **Save draft** and review the saved preview. Section actions also save
   the draft. Confirm **Publish saved draft** when ready. The page appears
   at its permanent address. Add it to the public menu separately.

The picker lists available local JPEG, PNG, WebP and GIF images. If a
managed upload has been archived, restore it or choose another image.
If the library cannot load, existing image paths remain in the form.

## Reuse a programme form

1. In **Campaign pages**, edit the programme’s questions, verification and optional fee. Publish the programme.
2. In **Pages**, open a draft and add **Programme enquiry form**. Choose the published programme, then select **Save draft**.
3. Review the questions, choices and fee in the saved preview. This preview cannot send email or create a request. Confirm and publish when ready.

You can use the same form on several pages. Change it once in Campaign pages
to update every placement. A visitor who opened an older version must review
changed questions or prices before sending. Validation and confirmation appear
on the programme page. The enquiry does not take payment.

Renaming the programme address keeps the link. A different programme using
its old address cannot take over. If a programme becomes unavailable, visitors
see a contact link and your saved selection stays in the editor. Choose
another published programme or hide the section before publishing again.
A page restore recovers its programme selection and uses the current questions.

## Edit the public menu

1. In **Site profile**, choose **Edit the primary menu**. The published list
   shows the links currently available to visitors.
2. Choose a destination and **Add link**. Publish a CMS page first to make
   it available here. Each destination can appear once, with up to 24 links.
3. Use **Move up** and **Move down** to set the order. A blank label follows
   the page title or site name. Give adjacent links the same group name to
   make a submenu. Programs and Blog keep their own lists.
4. **Show in menu** controls visibility. **Include in footer** also lists a
   visible link in Explore. Hiding a link leaves its page published. Removing
   it from the menu leaves the original page intact.
5. **Save menu draft**, compare the preview with the published list and check
   the links. Confirm **Publish menu** to apply the saved draft. Changes to
   identity and menu use separate forms. Save one at a time and reload after
   another editor changes site settings.
6. **Discard menu draft** keeps the live menu. **Restore previous menu** also
   discards unsaved publication work and switches back to the preceding menu.
   On first publication the previous menu is the original default.

Disabled modules and unpublished pages disappear from the menu. Hide or
remove unavailable destinations before publishing a new draft. Contact,
account and legal links stay available independently. Visitors can navigate
without JavaScript. Editing link order requires JavaScript.

## Choose the sender name for email

In **Integrations → Outbound Email**, leave **From Name** blank to use the
published site name. A private draft does not change outgoing mail.
A saved name stays in use until you clear it and save. If no published or
reference identity is available and there is no override, only the sending
address appears. The sender name does not change the sending address,
reply address or team notification inbox.

After changing mail settings, send a test to a mailbox you control and check
the sender in the received message. The outbox records delivery attempts.
SMTP acceptance alone cannot confirm that a message reached the inbox.

## Agent operations

Choose **Retrieved records** to collapse a long result in Support or
Enterprise. The answer and its source links stay visible. Expand the same
records without running the request again. If Enterprise receives an
incomplete answer, choose **Retry request** on that message. Text you have
started typing for your next question stays in the composer.

Enterprise Agent → Recent agent runs shows up to 12 recorded runs across customer support and the Enterprise Agent. Filter by agent and distinguish failed provider attempts from failed runs. A retry or fallback can produce an answer after a provider attempt fails. Use the trace ID to correlate an event with the dashboard. The explorer shows operational metadata and excludes chat content, tool inputs, and tool results.

Open **Integrations → Verify the AI connection** and select a saved model
and diagnostic mode. Text checks a fresh response; native tool round trip
checks a synthetic function call and exact result. The result shows model,
mode, elapsed time, trace ID and observed transfer/tool steps. A failed
probe does not change the production routing state or expose a raw upstream
error. A verified probe does not establish complete live agent behavior.

### Backend adaptation sequence

Reference revision [bapXphpAiBackend `2392570`](https://github.com/bapxmediahub/bapXphpAiBackend/commit/2392570522c140345e4710b583f92e64f0ec8f40).

| Priority | Reference capability | Nebo adaptation and verification |
| --- | --- | --- |
| 1. Provider triage ([#82](https://github.com/getwinharris/nebowellness_php_cms/issues/82)) | Correlated HTTP responses and observed provider spans | Reuse Nebo's existing trace IDs and model-routing health. Validate retry, fallback, timeout, and response production independently with synthetic provider responses. Add first-byte duration and token counts only when observed. |
| 2. Owner monitoring ([#85](https://github.com/getwinharris/nebowellness_php_cms/issues/85)) | Separate monitoring and chat views | Keep dashboard trends, chat and operational diagnostics distinct. Use bounded server-side time and surface filters when expanding beyond the recent-runs panel. Verify admin authentication and avoid exporting chat content as telemetry. |
| 3. Tool policy and evaluation | Separate Support and Enterprise allowlists, runtime instruction manifests and golden evaluations | Map existing Support routing and Enterprise tools to Nebo's public, customer-owned, and admin scopes. Use fixed manifests only if policy moves out of PHP. Test guest and customer denials, module gating, source selection, and draft confirmation. Use clinic-approved copy and synthetic data. |
| 4. Chat history and feedback | Private conversations, pending-turn checkpoints, replay handling, and explicit feedback | Choose retention and deletion rules before storing new message content. Keep current MySQL ownership and audit boundaries. Validate durable idempotency and interruption handling before adding history, exports, or feedback. Treat an explicit feedback signal separately from the number of replies produced. |

The reference implementation describes its role policy in [Runtime Agents](https://github.com/bapxmediahub/bapXphpAiBackend/blob/2392570522c140345e4710b583f92e64f0ec8f40/docs/runtime-agents.md) and trace and evaluation semantics in [Agent Observability](https://github.com/bapxmediahub/bapXphpAiBackend/blob/2392570522c140345e4710b583f92e64f0ec8f40/docs/agent-observability.md).

## Search performance

Open **Dashboard → View reports** for GA4 sessions, active users, engaged sessions and landing pages, plus Search Console clicks, impressions, CTR, position, queries and pages. Choose 7, 28 or 90 dates ending yesterday in UTC. Google groups Analytics data by property time zone and Search Console data by Pacific time, and may finish processing recent dates later. The owner session reuses results for 30 minutes. A transient failure displays the date of its last successful result, for up to seven days. A denied request clears the affected cached report.

In **Integrations → Google reporting**, enter the numeric GA4 property ID and the exact Search Console property. Enable the Analytics Data and Search Console APIs in Google Cloud, grant a dedicated service account GA4 Viewer and Search Console restricted access, and paste its JSON signing key. A blank key field keeps the saved credential. To rotate, save the replacement and remove the old key in Google Cloud. Disconnect removes the local credential. Customer Google sign-in uses its own client and scopes.

The GA4 measurement ID configures visitor measurement separately from report access. Eligible signed-out homepage and About visits require opt-in in **Privacy → Audience measurement preferences**. Advertising also requires the owner to enable the saved destinations. General landing links may include a single `utm_source=google`, `facebook` or `instagram` for Analytics. Other query parameters and fragments exclude the visit. Measurement runs in an isolated frame without access to forms or chat. Verify provider receipt with a designated test property before using results to assess campaigns.

[GA4 Data API](https://developers.google.com/analytics/devguides/reporting/data/v1) · [Search Console API](https://developers.google.com/webmaster-tools/v1/api_reference_index) · [Google site verification](https://support.google.com/webmasters/answer/9008080)

### Owner-managed programmes

In Campaign pages, use the existing title, summary, body, image and enquiry settings. Enable Show in homepage programmes, enter a stable lowercase category key and label, optional duration, and numerical display order. Only published opted-in campaigns are included; the public cards lead to their own detail pages. Other campaigns remain separate. Draft or uncheck to remove a card. Category links in the menu and homepage filters come from published programmes. Legacy focus-area links fall back to Contact if their category no longer has a published programme.

#### Edit and preview programme details

1. In **Campaign pages**, choose **Edit**. The Markdown body appears first.
   Keep approved care guidance and any clinical limitations intact.
2. Choose **Add text** for a heading, paragraphs or a Markdown list. Choose
   **Add FAQ** for one question and answer. Move sections up or down, clear
   **Show on page** to hide one, or use **Undo removal** to recover the
   most recently removed section before saving.
3. Choose **Preview details** to see the body and visible sections. Preview
   leaves published content, enquiry settings, payments and uploads alone.
   A stale revision requires reloading the campaign before trying again.
4. Check **Custom enquiry fields** and preview the form separately.
   **Enable payment after approval** reveals the INR price. Keep it off for
   enquiry-only programmes. The gateway and programme switches are independent.
5. Check the publication status before saving. Saving a published campaign
   changes the public page immediately. Saving as draft removes it from public
   listings and detail pages. Verify the page, enquiry link and homepage card.

Each campaign can contain 20 sections. With visible sections, keep the body,
headings, answers and separators within 12,000 characters combined. A visible
section needs text before publication and an FAQ also needs a question.
Before publication the complete public lookup, including the summary, must
also fit in 48,000 encoded bytes. If a long multilingual page exceeds that
limit, shorten the summary or visible text. Drafts can still be saved.
These sections belong to this campaign. They do not change another page.

### Homepage Foundation figure

Admin → Settings → Homepage Foundation accepts the clinic-confirmed minimum historical customer count. A positive integer renders with a plus sign; blank hides it. It does not count accounts, orders, or enquiries. The programme and visible practitioner counts are derived from published records, and the focus-area count reflects the four displayed care areas. Editing the figure uses the settings revision to reject stale writes.

## Customer relationship workspace

**Enquiries → Support inbox** provides ticket status filters, conversation requests, server-generated handoff notes, private staff notes, customer-visible replies and revision-guarded status changes. Saving a reply does not send email or WhatsApp automatically. **Customers** groups bounded recent records by reported email; a reported address is not verified identity. **Agent sessions** provides owner-only JSON downloads of visible conversation and actual execution metadata. Public chat is durably saved only when opted in or submitted as a ticket; owner chat is archived automatically. Expired 30-day records are hidden and eligible for owner cleanup. Never enter passwords, verification codes or medical records. This is not a clinical record system.

### Choose a WhatsApp number for Support

In **Site settings → Public contact channels**, enter telephone and WhatsApp
numbers separately. Use international format, including the plus sign and
country code. **WhatsApp for Support** can use one listed WhatsApp number
or **Off**. Save the form and check the selection after reload. Off leaves
your public WhatsApp and telephone links in place.

Sites without an explicit choice keep the first saved WhatsApp number.
After you save a selection, reordering numbers keeps that choice. Removing
it turns the handoff off. Without JavaScript, save a new number with Off
selected, then choose that number and save again.

Visitors can review a general topic, change it, or cancel without leaving
Support. **Open WhatsApp** checks the destination again. Only the reviewed
phrase opens in WhatsApp, where the visitor can edit or send it. The chat
and ticket contents stay out of that link. If the destination changes,
reload the page or use Contact. See [the agent guide](agent-harness.md).



## Consultation fee catalogue

In **Settings → Consultation fee catalogue**, add or edit an ordered fee card. Drafts remain visible only in Admin. Choose Published to make a fee visible on Contact and available through the shared read-only agent tool. The editor displays the saved amount and visibility as a preview. Prices are stored as integer minor units; choose a supported two-decimal currency, enter a nonnegative amount (zero is permitted for a free consultation), and give minimum and maximum durations in minutes. Set optional specific inclusions or shared general inclusions. Reload before retrying a stale edit. A consultation enquiry uses the existing verified Contact workflow; it never creates a charge or a confirmed appointment.

Rich-text content accepts Markdown, simple safe HTML, headings, tables and approved links/images. Embedded active content, arbitrary attributes and unsafe URI schemes are removed during rendering. Use plain content and the existing media picker rather than embedded scripts.

## AI editorial suggestions

Open Blog, enter a title and request AI draft for an empty article, or Enhance for an existing headline or article body. The configured provider must return a completed response. The suggestion is shown separately in the editor; Apply changes only the current form and Discard retains the original. Saving is still an explicit owner operation. An in-flight suggestion is discarded if the article, title, template, reference or edit session changed.

Content suggestions are bounded and must preserve existing rendered link destinations, images and alt text. Invalid, incomplete or unavailable provider output never replaces the article. New drafts do not invent links or claim to have read a source URL. Review all medical claims and editorial meaning before saving. Enterprise draft forms also reject incomplete model output and ignore model-supplied owner-only fields (including image, price and tax settings).

Local browser acceptance with an existing Playwright/Chrome development environment: `node tests/browser/blog-editorial.cjs`. This exercises the real PHP view with synthetic suggestions, not production owner access.
