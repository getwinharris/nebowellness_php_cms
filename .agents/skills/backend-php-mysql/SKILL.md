---
name: backend-php-mysql
description: Use when editing PHP controllers, services, hosted MySQL persistence, authentication, agent context, orders, reviews, media metadata, payments, or audit behavior.
---
# PHP collection and remoteDB backend

- Follow the root `AGENTS.md` repository contract.
- Keep route -> controller -> service -> JSON-compatible collection boundaries through `DatabaseService`; extend existing services instead of creating parallel stores.
- Existing hosted remoteDB is authoritative for admin-editable business records. Development uses the existing configured remoteDB endpoint; do not provision a local database engine. Never create local product, category, consultant, order, user, setting, media-metadata, or secret copies.
- `storage/schema/collections.php` declares collection shapes. `bapXcms db init` creates tables. `db sync` is only a compatibility alias for initialization; it does not import or export JSON/YAML.
- Blog bodies remain Markdown with YAML frontmatter. Use `SiteProfileService::contentPath('blog/posts')` for the active installation. Image binaries remain in `assets/images/` or writable upload storage.
- Write new upload and usage metadata to the remoteDB collection `media_files`. Keep historical YAML and bundled assets readable and protected. Check provenance and current references before archiving uploads. For bundled site artwork, only change the separate library-visibility record after resolving the ID against the local scan. Preserve original URLs and allow restoration.
- Filter customer/support context through `AgentContextService`. Expose the bounded owner aggregate through a model-selected read-only tool, not an eager dump for every request. Keep personal customer data out. Do not force irrelevant tool calls for greetings, clarifications or creative work; record direct inference separately from inference using retrieved records. Enforce relevant evidence for current business claims, and never credit a previous failed provider exchange.
- Migrate existing agent tools through the NativeAbilityRegistry and AbilitySchema contract; keep stable provider names, recheck trusted scope/module at invocation, validate output, never interpret unavailable data as empty success. Follow the native abilities audit and verify skills before exposing any new capability.
- Keep both agent surfaces on the shared AiClient native tool harness. Consult provider documentation and use loopback protocol fixtures before changing retry or routing behavior. Count logical failed turns for model switching; record individual HTTP attempts separately. A transient Google 503 may retry the same provider request once within its deadline; do not replay executed tools or report provider success from a canned fallback.
- Check both agent routes with Tamil, Chinese, identity and follow-up messages. Assert an actual completed provider turn, final-attempt model credit, and verified evidence for record claims. Test missing finish reasons, a delayed alternate after 503, and failure context isolation. No phrase lookup or prompt template may author a conversation. Use fixed operational labels for failures. Inspect the live trace before attributing a failure to a provider.
- For chat failover, validate the cleaned answer and required evidence before recording success on each model. Exercise both actual routes with `node --test tests/agent-failover.test.cjs tests/provider-trace.test.cjs`. Verify the configured threshold (default three), fresh evidence per exchange, direct greetings and separate surface counters. Simulate HTTP 429 on each route and check both chats skip a paused model, respect longer Retry-After delays, recover at expiry and fail visibly when every route is paused. Run `node --test tests/remote-collection-contract.cjs` to check concurrent cooldown writes. Include a stalled first connection and measure the actual remaining transport budget for third-route tools. Use loopback with synthetic keys for quota tests and reserve live checks for spaced single-target diagnostics. Use fixed reason codes in the audit and check the trace before attributing a public 503 to an upstream outage.
- Provider diagnostics must use the pinned saved model and shared native transport. Verify the exact fresh response and, for tools, a model-origin synthetic challenge round trip; never count a generic HTTP 2xx or nonempty answer. No business tools, routing state mutations, raw provider bodies or keys in diagnostic evidence. Follow docs/research/rea/contracts/provider-diagnostics.md.
- Editorial generation must require an explicit successful provider finish reason, reject truncated/refused output, validate reviewable Markdown and ignore model-proposed owner-only fields. Return bounded truthful errors without raw upstream diagnostics. Never persist an AI suggestion before an authorized ordinary save.
- Scheduled visits at `/book` use AppointmentService. Serialize calendar writes with the settings lock in DatabaseService::changeBooking. Test competing sessions, expiry, price changes, payment checks and intake ownership. `ConsultationService`, `consultation_messages`, and `consultation_signals` are retained legacy code; historical appointments remain owner-accessible. Do not restore legacy initiation, messaging, calls, or WebRTC without an explicit product change.
- When direct MySQL is unavailable, use the collection-allowlisted `DatabaseService` protocol at lowercase `/remotedb`. Configure its credential through Admin -> Integrations/MySQL secrets. Never expose arbitrary SQL, credentials, or secret records. An empty remote password fails closed; preserve the 503 rejection.
- Use the existing gateway client and SecretService. Keep Cashfree pairs in the protected integration record and the encryption key on the serving host. Verify signed callbacks and fetch provider state before crediting an appointment.
- Use `bapXcms read blog <slug>` and `bapXcms write blog [slug]` for blog operations. Business records must be read and written through the existing authorized collection flows.

- Public discovery uses the published site profile and the shared page projection for both the sitemap and assistant directory. When changing a public route or publication rule, check GET and HEAD, canonical links under a second origin, disabled modules, drafts and storage failure. Keep the assistant guide synchronized with actual OpenAPI operations and MCP grant requirements. Never advertise an enquiry as a confirmed booking.

## Testing

For manual form checks, use [ChatGPT’s built-in Browser](../../../AGENTS.md#testing)
(`@Browser`). Compare the response and reloaded form with an authorized
server-side read-back. For write-only credentials, verify the masked status
and report any provider connection check separately. Keep secret values private.

Run `php -l` on every changed PHP file and then `./bapXcms test`. Default CI must not provision MariaDB or another SQL server. Use disposable JSON-file fixtures and the actual remoteDB client contract. Keep historical engine-specific evidence distinct from rerun tests. For storage changes, exercise the affected admin page against the remote database. Confirm transport, non-2xx, and invalid-response failures surface visibly; repeated reads are memoized within a request; and mutations invalidate cached reads.

For outbound identity changes, inspect SmtpMailer::buildMessage using
synthetic addresses. Verify the published name, private draft isolation,
explicit and legacy overrides, clearing, unreadable settings and Unicode
names. Exercise save and reload with a loopback secret store. Do not send
real mail to test how a display name is built.

## Keeping this skill current

Update when a service boundary, remote mutation protocol, consultation product policy, or runtime store changes. Read `storage/schema/collections.php` first because it is canonical.

- External MCP reads use the published or explicitly delegated owner reports projection, independent expiring digest-stored grants, per-request authorization, bounded JSON and no browser session. Do not provision real grants during automated testing or expose session tools. Confirm normal grants cannot call owner reports and revoked report grants lose access immediately. Follow docs/research/rea/contracts/mcp-read-transport.md. Run `node --test tests/mcp-http.test.cjs tests/public-webmcp.test.cjs` against the isolated router. Test both the 2026 metadata and 2025 initialization paths, mixed-version rejection, revocation and provider-independent public HTTP parity. Keep grant lookups direct in auto mode and remote only in explicit remote mode. Compare each shared published read through `AgentToolRegistry::executeModelCall` as guest Support, signed-in Support and authenticated admin chat. Preserve the trusted session loader and owner-only aggregate boundary. Verify an enquiry-form response cites only an observed campaign handoff, including after failover.

- Appearance uses the canonical settings row and a revision-guarded narrow
  patch. Populate the form from the same snapshot as its revision. Validate
  the complete interaction object on save and resolve it again before display.
  Keep ordinary settings edits and palette resets independent of this object.
  Reject missing/legacy-only settings rather than shadowing them with
  a partial canonical row. Merge all ordinary settings patches under the
  database row lock; do not replay full stale records. Decode each accepted
  brand image before storage, register immutable uploads in media_files,
  and preserve old assets through the reference-aware archive workflow.
  See docs/research/rea/contracts/brand-asset-safety.md and the disposable
  real-route integration suite; do not test owner mutations on production
  without an authorized test plan.

- The shared published_site_identity ability reads only the canonical
  published profile and existing public contact channels. It is a bounded
  read, not raw settings or an editor endpoint. Keep draft/history/admin
  labels out of the native registry and MCP projection, and test both agent
  routes against actual scoped records using the loopback provider fixture.
  See docs/research/rea/contracts/published-site-identity.md.

- Storage architecture (#186): preserve private JSON/PHP-session agent state,
  MD/YAML knowledge and blog content, and authoritative remoteDB business
  records. New conversations archive through PrivateAgentJournalStore outside the
  public root. The legacy v1 collection remains a compatibility boundary;
  do not delete or duplicate production history during migration.
  Explicit remote mode must refuse a self-referential endpoint. The
  loopback contract fixture is test-only, not a production file database.

- For a public JSON read, trace the fixed GET path in
  `ProjectMapService::PUBLIC_READS` through `ApiController` and the
  `public-http` registry. Reuse the published service projection and
  validate both input and output with the native schema. Keep customer,
  session and owner operations outside this scope. Exercise wrong methods,
  disabled modules, malformed and ambiguous records, private-field
  sentinels, throttling and an unavailable source in
  `node --test tests/remote-collection-contract.cjs` and the local smoke
  suite. Verify the advertised OpenAPI example against the output schema.

For journal export changes, test both current private files and legacy
remoteDB sessions through the owner route. Verify role denial, omitted turn
counts, the size of the formatted JSON, redaction and unchanged source
records. Re-run `node --test tests/private-agent-journal.test.cjs tests/remote-collection-contract.cjs` including retries of pre-upgrade events.

### Programme sign-in

Verify customer destinations with `node tests/browser/cashfree-settings.cjs programme-auth`.
Use disposable loopback users and a local mail queue. Test ordinary and
programme sign-in, two tabs, validation retries, disabled and unpublished
programmes, the admin landing page and one-time Google state denial and replay.
Inspect the local OAuth redirect without following it to a provider. A successful
real Google exchange remains separate acceptance.

When checking chat prices, test the same question on both surfaces. Compare
the retrieved amount and currency, rendered answer and A2UI metric. Include
a separate programme price in the test. Distinguish a retrieved fact mismatch
from provider timeouts and failed attempts using the owner diagnostics.

### Service payments and receipts

For scheduled visits, trace ConsultationFeeService → AppointmentService →
PublicController and the booking-specific Cashfree return and webhook.
Compare the selected fee, currency and payment flag with the held snapshot.
Test a price or flag change during a hold and require a fresh selection.
Use revision-checked settings writes with an audit event, then compare a fresh
read of the catalogue and the public projection. Keep installation prices out
of code. Do not rewrite past bookings or independent programme fees.

Cashfree settings saves already perform a protected read-back. Check the
save result, timestamp and encrypted record presence without printing key
material. Use the saved connection check for the selected environment after
the last save. A previous probe cannot validate a replacement pair.

Run `node tests/browser/cashfree-settings.cjs checkout` for the loopback
order, SDK and signed webhook rehearsal. Also run the `customer`, `cash` and
`campaign` modes for ownership, write-only credentials and fee controls.
Keep the customer session and capture checks server-side. A browser return
or a paid label alone cannot authorize a receipt. Protect against duplicate
capture, a changed amount, and exposure of clinical answers and provider IDs.
Record merchant connectivity, live settlement and inbox delivery separately.
- For managed image uploads verify both remoteDB inventory and file durability. Run `node --test tests/managed-media.test.cjs` and check the same public URL and authorized picker across a clean release. Never assume a media row proves the file still exists.

## Owner credential forms

Keep provider field names, destinations and help links in
`OwnerIntegrationSetup`. Use the authorized, CSRF-protected Integrations
route and a revision from the same read as the displayed state. Exercise
unknown fields, stale revisions and blank preservation. Keep Cashfree on
its separate encrypted pair path. Never pass field values through model
tools, agent messages, logs, HTML or audit metadata. Exercise the setup
scenarios through `node tests/browser/cashfree-settings.cjs cash`.

Test reporting consent independently of customer login. Bind approval to the
owner, PKCE, settings revision and selected property. Verify access before
saving and test stale grants, failure states and removal. Exercise simultaneous
first-party counter writes with the isolated remoteDB contract fixture.
