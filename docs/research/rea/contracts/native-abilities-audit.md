---
type: doc
title: Native abilities audit and first reference implementation
description: Source-backed migration from existing agent tools into a typed shared capability contract.
category: docs
---

# Native abilities audit (issue #148)

## Baseline and reference evidence

Baseline Nebo main 954d892c5af4d246abb75dd485e351d0b1a775e7.
Native REA skills selected: rea-wp-abilities-audit, rea-wp-ability-development,
rea-wp-abilities-api, rea-abilities-api-implement, rea-wp-abilities-verify.

Read the exact archived WordPress 7.1.4 class-wp-ability.php and
class-wp-abilities-registry.php and WooCommerce 11.3.0 AbilitiesRegistry.php
and AbstractDomainAbility.php; all four selected source hashes match the
pinned REA inventories. WP_Ability::execute performs input normalization,
validation, permission checks, domain execution and output validation.
WooCommerce's domain ability base delegates to shared domain helpers;
the MCP adapter separately checks exposure and permission before execution.
The official skill audit/verify guides require actual backing-service,
side-effect, output and permission checks, not copying a REST controller.

## Current invocation boundary

SupportController::ask → SupportBotService::answer constructs the support
registry with context scoped to the authenticated user. AdminController
constructor enforces admin authentication and CSRF for POST; agentAsk
constructs the admin registry. Neither model chooses the registry scope.
AgentToolRegistry::declarations ranks the role/module-filtered catalog;
AiClient translates it to Google or Chat Completions. executeModelCall
validates arguments, dispatches run, bounds output and records the model-origin
trace. Previously it accepted any non-error array as a successful result,
without a typed output contract.

This is a static audit of the internal tool set. No HTTP/MCP exposure,
write authorization or runtime-read-only proof is granted merely by listing
a tool. Verify each migration against the actual backing path and data.

| Existing model tool | Scope / module gate | Backing service or operation | Output / risk to resolve |
|---|---|---|---|
| published_consultation_fees | support and admin; independent | ConsultationFeeService::published, canonical settings | Native v1; exact monetary units and duration, published-only; missing settings unavailable |
| published_practitioners | support and admin; independent | ClinicKnowledgeService::practitioners → ConsultantService::all | Native v1; visible-only typed fields, explicit malformed-source error and fixed source URL |
| published_programmes | support and admin; campaigns | ClinicKnowledgeService::programmes → CampaignPageService::published / homepagePrograms | Native v1; published and eligible homepage cards, bounded typed projection and module recheck |
| published_programme_detail | support and admin; campaigns | ClinicKnowledgeService::programmeDetail → CampaignPageService::findPublished | Native v1; exact slug, draft/ambiguous miss, bounded body and typed errors |
| search_clinic_knowledge | support and admin; source-specific module gates | ClinicKnowledgeService::search/rank | Native v1; bounded typed lexical excerpts, strict module snapshot, source failure fails closed |
| search_articles | support and admin; blog | ClinicKnowledgeService::searchArticles → BlogService::all(false, modules) | Native v1; stable list shape, Unicode terms, actual file slug and module checks |
| published_programme_form | support and admin, public HTTP and authorized MCP with campaigns enabled | CampaignPageService::publishedForm | Published /book invitation or public questions, optional price in paise and same-site form URL. No answers, identities, submission or reservation. |
| clinic_context | support only | SupportBotService::toolContext → AgentContextService::supportContext | Native v1; trusted support session only, explicit account intent and ownership, typed public and owned projections, no external exposure |
| owner_dashboard_summary | admin only | OwnerAbilityService::dashboard | Native v1; current structured counts, optional shop totals clearly not captured revenue |
| appointment_summary | admin only | OwnerAbilityService::summariseAppointments | Native v1; historical only, stable count/status map and scope |
| recent_orders | admin; shop | CommerceAbilityService::recentOrders → OrderService::all | Native v1; bounded owner-only order summaries |
| catalog_categories | admin; shop | CommerceAbilityService::categories → CategoryService::all | Native v1; bounded typed list |
| find_order | admin; shop | CommerceAbilityService::findOrder / orderSummary | Native v1; explicit owner lookup, no customer identity or address, stable empty list |
| product_status | admin; shop | CommerceAbilityService::products → ProductService::all | Native v1; offer window, stock, owner visibility and bounded results |
| sales_summary | admin; shop | CommerceAbilityService::sales | Native v1; explicit INR minor units, rolling period, confirmed/pending stored totals, confirmed units; not captured revenue |
| support_enquiries | admin only | OwnerAbilityService::supportEnquiries → SupportTicketService::inbox | Native v1; stable counts, explicit overlapping topic inference, no ticket identities or text |
| campaign_pages | admin; campaigns | OwnerAbilityService::campaigns → DatabaseService campaign_pages | Native v1; bounded draft/published owner projection, strict slug/status/URL |
| therapy_enquiry_summary | admin; campaigns | OwnerAbilityService::summariseTherapyEnquiries | Native v1; aggregate only, bounded rolling days, valid slug, malformed dates unavailable |
| coupon_status | admin; shop | CommerceAbilityService::coupon → CouponService::diagnosticEligibility | Native v1; actual cart and usage context, unknown eligibility where missing |

All legacy tool names stay unchanged until migrated, and no legacy tool
is presented as a completed typed native ability. ProbeTools remains an
isolated synthetic diagnostic, not a business capability. No arbitrary SQL,
runtime scripts, file paths, external action or writes are registered.

## First implementation: published_consultation_fees v1

The canonical service is already used by the public Contact view and the
owner settings flow. NativeAbilityRegistry defines version, category,
existing provider name, input/output schema, read-only/destructive/idempotent
annotations and trusted surface/module scope. Discover/inspect filter the
native catalog; invoke rechecks scope and any required module, validates
arguments, calls the domain service directly, validates output and enforces
the existing 48,000-byte result budget. Return stable safe error codes
alongside an error message; never use a successful empty result for a
failed or missing settings read. An existing configured empty catalogue
is valid; drafts and internal fields are never returned. No provider tool
name or successful payload is changed.

AbilitySchema is an intentionally limited, bounded native subset, not a
complete JSON Schema implementation. Only the types/keywords needed by
these audited native definitions are accepted. Provider projections keep
the existing compatibility behavior. The domain fee normalizer enforces
cross-field currency, minor-unit and duration rules. The metadata
inspection methods are internal PHP methods; external authorization and
MCP remain future issues.

## Acceptance and evidence

- RED: the old actual internal fee call in test mode returned a successful
  empty result when the canonical settings row was absent.
- GREEN: tests/native-ability.test.cjs verifies unavailable result and
  error trace without credited evidence, exact version/annotations,
  invalid input, unknown scope/name and invalid extra output fields.
- tests/consultation-fee-integration.php: real disposable MariaDB
  draft/publish/unpublish, exact USD amount and inclusions, stale revision,
  independent scopes, unchanged database before/after each read,
  strict schema, and missing settings versus configured empty.
- Existing native provider fixture, editorial and agent regression suites
  must pass. Test the actual production Contact and Support routes after
  exact deployed-source verification. A provider outage is not a tool
  contract failure or proof of successful final inference.

This first reference ability established the migration pattern. Issue #150
migrates three further public read capabilities with the same contract.
mcp-01 and mcp-05 remain partial; external discovery/transport and full
catalogue migration are separate obligations.

## Second implementation: published clinic reads (issue #150)

- Use existing ClinicKnowledgeService and CampaignPageService for the
  practitioner list, homepage programme list and exact published detail.
  Move the old detail implementation out of the agent registry; preserve
  the provider function names and existing success keys.
- Public field types and bounds are checked before conversion; missing
  optional text is empty, malformed source is unavailable. Hidden
  practitioners and draft programmes stay excluded. Unknown/draft/ambiguous
  exact detail returns ability_not_found, without guessing a record.
- Campaign availability is checked on discovery and again at invocation
  against canonical settings. The published list uses the existing homepage
  eligibility and ordering rules. The body remains the existing bounded
  text projection (up to 12,000 characters), not an unbounded raw document.
- Native input constraints are authoritative. The provider declaration
  adapter projects only the established supported input vocabulary;
  server validation rejects malformed slug/extra fields regardless of
  the provider's schema support.
- RED/GREEN: tests/native-ability.test.cjs verifies catalog membership,
  disabled discovery and execution, invalid slug, no record, empty
  list, Google and compatible declarations. CI executes seeded MariaDB
  tests/native-public-ability-integration.php for both surfaces, publication,
  visibility, exact schema, missing/draft/ambiguous record, malformed source,
  stale module gate and unchanged durable state.

Next migrate public lexical search and blog lookup, then separate public
clinic context from owned account data and type the owner aggregate
capabilities. External MCP remains gated on verified catalogue/actor
contracts. Do not expose legacy untyped functions to external clients.


## Third implementation: public knowledge and article search (issue #154)

The same audited WordPress ability execution contract and native
rea-wp-ability-development / rea-wp-abilities-verify skills govern these
two read-only migrations. Preserve the model function names. The shared
ClinicKnowledgeService projects public data; BlogService provides the
existing publication filter with an optional strict module snapshot.
The native search path never creates directories on read. A missing,
unreadable, aliased or oversized article source fails closed. Source URLs
are canonical local paths; malformed slugs and public text are rejected.
The lexical ranker accepts bounded Unicode terms and deterministically
limits returned hits to five. Article search returns found/articles even
when empty; knowledge search distinguishes an unavailable source from zero
matches. Required-source errors withhold the whole search result rather
than present an incomplete corpus as complete. The existing publication
date/scheduling semantics are not expanded by this migration.

Red/green tests in tests/native-ability.test.cjs exercise unknown/malformed
input, empty versus unavailable, disabled discovery, actual temporary
Markdown files and no directory creation on read. The strict MariaDB
public ability integration exercises real published programmes and the
existing article files, module rechecks and draft exclusion. Native
catalogue coverage is six of 18; owner and session-owned tools remain
internal legacy until migrated. External transport is not enabled here.

## Fourth implementation: owner operational reads (issue #156)

Read the audited native REA ability design/verification and WooCommerce
domain-service contracts. Move five owner-only read projections into
OwnerAbilityService and register through NativeAbilityRegistry. The
trusted admin surface selects the scope; support cannot discover or
invoke these names. Campaign/module state is rechecked at execution.

- Dashboard returns current stored counts, never persona text or a claimed
  period report. Commerce is omitted when disabled. Existing Razorpay
  checkout uses INR/paise; confirmed and pending order totals are integer
  minor units, separately labeled and not represented as captured revenue.
  A stored non-INR currency or malformed amount is unavailable.
- Historical appointments use a stable zero-filled status map with other
  for legacy status. Support tickets exclude empty id-only records, return
  status/count/topic interpretation and awaiting-reply aggregates even for
  zero rows; topic counts overlap. No identifiers, raw ticket content or
  personal fields are returned. Unknown topics fail input validation.
- Owner campaign metadata includes drafts without a public URL, returns
  total matches and at most 20 summaries, with strict slug/status and a
  deterministic selection order. Therapy requests count only the matching
  campaign within a rolling 1–90 days (default 30); invalid stored dates
  are not silently treated as absent data. These are not confirmed sessions.
- Native schema adds the limited nullable scalar and finite numeric subset,
  plus optional argument omission. Compatible provider null for a known
  optional argument is normalized only at invocation; extra keys or
  required null remain invalid. Existing names and provider projection
  stay stable. Successful shapes are deliberately normalized in this
  migration; no separate legacy fallback for migrated operations.

The red/green test covers owner-only discovery/execution, stable empty
results, module denial, optional input and invalid bounds. The disposable
MariaDB integration seeds representative counts and records, verifies
both roles, exact output, no private fields and no business-state changes.
Actual configured read-only results were checked separately. Eleven of
18 internal tools are migrated; shop-specific and session context remain
legacy. External MCP, A2UI and authenticated live owner acceptance remain
separate gates.


## Fifth implementation: existing commerce reads (issue #158)

The six existing shop abilities are typed and stay owner-only and shop-module-gated. No shop activation or new commerce capability is introduced. Native dispatch rechecks actual module state; it does not trust a stale discovery. Stored order totals are integer INR minor units, with confirmed and pending totals separated, not evidence of captured payment revenue. Sales uses a bounded rolling period and rejects unavailable dates rather than silently counting them. Order details exclude customer identity and address and bound item lists. Coupon diagnostics reuse the canonical eligibility rules, without an invented cart; missing actual cart or required customer usage context produces unknown eligibility, not a positive claim.

The focused contract test and disposable MariaDB integration cover permission denial, bounded results, exact money, offer windows, period filtering, coupon context and unchanged business state. Seventeen of eighteen legacy names are migrated; session-specific clinic context remains and external transport is not yet enabled.


## Sixth implementation: session context and catalogue completion (issue #160)

The final legacy name uses the same native registry, with a trusted loader supplied by the support request. Admin and any caller without that loader cannot discover or invoke it. There is no email or identity argument. Only a signed-in customer explicitly asking about an account may receive their own bounded order summaries; public questions, guests and admins on the support surface receive no owned order records. Cart content is request-scoped to cart/checkout questions. Private account/cart answers are not retained in the conversational memory. Public catalogue, navigation, published articles and contact channels are distinct typed projections; actual modules are rechecked and contradictory or unexpected output fails closed. No private user object, email, shipping address or raw settings reaches the result.

All 18 existing names are now defined by NativeAbilityRegistry. The model adapter delegates argument validation, scope discovery and invocation; there is no second business-tool dispatch table. The union/permission contract test, real synthetic model transport fixtures and disposable MariaDB account isolation exercise this boundary. External MCP transport is still a separate capability and session context must not be exposed externally.
