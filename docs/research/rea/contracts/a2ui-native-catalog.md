# Native A2UI catalog foundation

Issue #167; depends on native ability contracts (#148–#163) and retail
retirement (#165). Reference: A2UI v1.0 at
`36725eee042da90c526f469f94246f96e16fdc35`,
`specification/v1_0/docs/a2ui_protocol.md` (Catalog structure and schema
conventions), and `docs/a2ui_custom_functions.md` (function boundaries).
Native guidance: rea-wp-abilities-verify and rea-wp-abilities-audit.

## Implemented local contract

- `A2uiCatalogService::catalog()` describes a versioned read-only custom
  catalog: literal Text, Stack, Metric and Card. No renderer function exists
  yet. Server-side native ability metadata is separate from renderer-side
  functions; it is never a permission grant or a remotely callable endpoint.
- `validComponent()` validates an ASCII subset of component IDs, exact
  component/property schemas, bounded literal text and child references.
  Unknown properties, dynamic data bindings, self/duplicate child references
  and executable components are rejected. Text remains data: the future
  renderer MUST use textContent, not innerHTML.
- `serverAbilities()` accepts only an already trusted scoped
  NativeAbilityRegistry, intersects discovery with an explicit service
  read allowlist and checks readonly/non-destructive annotations. Disabled
  modules and owner-only tools remain inaccessible to support; private
  session context, legacy retail tools and arbitrary writes are excluded.

## Native read-only runtime snapshot

Both agent endpoints now use the same server-side projection of successful
native model-tool results. A fresh accepted tool-backed answer may carry one
A2UI v1.0 `createSurface` envelope with the explicit catalog ID and a
bounded, validated literal tree (root, max 48 nodes, depth <= 6). Initial
projections cover published consultation fees, programmes, article searches,
owner historical appointment summaries and owner therapy request summaries.
The projection independently checks scope and the native output schema;
it cannot invent a price or count, accept model-authored HTML or expose
arbitrary tool records. Partial lists are labelled; historical appointments
and enquiry requests are not represented as confirmed appointments.

The common PHP-to-JS integration uses `AgentToolRegistry::observedUi()`,
`A2uiCatalogService::observedSurface()`, and `assets/a2ui-readonly.js`.
The browser repeats schema and complete-tree validation before committing
one DOM subtree with literal textContent. Unknown, duplicate, missing,
orphaned, cyclic or shared-child nodes and function calls are rejected.
The ordinary answer and source links remain available. No UI result is
written to session history, journals or model prompt memory; restored
answers are deliberately text-only rather than stale records.

## Remaining acceptance

This is an implemented read-only snapshot subset, not a complete
A2UI-conformant SDK. Incremental updateComponents/updateDataModel/deleteSurface,
live bindings, catalog negotiation, model-authored surfaces, renderer functions,
typed authorized user actions, confirmation, and production acceptance remain
outstanding. No new route or mutation is exposed. Add these through separately
scoped PRs; keep server abilities and renderer functions distinct.

## Tests

`node --test tests/a2ui-catalog.test.cjs` uses synthetic literal data and
trusted support/admin registry fixtures. It verifies strict payload
validation and role/module discovery without querying live records or executing a UI function. The same test suite
exercises full tree validation and a DOM fixture which throws on innerHTML.
`tests/agent-session.test.cjs` uses an isolated loopback model provider and
synthetic PHP sessions to prove both real chat routes project actual observed
tools, deny failed/direct responses and omit UI from replay/history.


Chromium fixture acceptance: `NODE_PATH="$HOME/node_modules" node tests/browser/a2ui-readonly.cjs`
renders the actual PHP Support and Enterprise templates, sends mocked
read-only JSON responses through their actual chat scripts, and verifies
literal text, no overflow, malformed-surface fallback and zero page errors
at 1440, 375 and 390 pixels. The separate loopback provider/session test
proves the server projection. Neither fixture is live authenticated
production acceptance.

## Customer support rendering and delivery receipts

The native `rea-wp-interactivity-api` adaptation keeps the public conversation in
`assets/support-chat.js`. Only successful `model_with_retrieval` replies reach
the shared read-only renderer. Validation failure leaves the text, retrieval
label and unique permitted source links available. History restores plain
answers, links and the recorded archive status. A navigation request can
open a destination only for an explicit application action with the same
approved internal link. The renderer has no mutation or navigation authority.

An explicit ticket submission needs the application action response and a
ticket identifier accepted by `SupportTicketService::track()`. A missing
receipt leaves the draft and the pending retry identifier intact. The
controller returns `archive_status` independently of ticket delivery. Only
`saved` confirms that a conversation was archived. Starting a new chat
resets the local opt-in and leaves existing saved records alone.

Run `node --test tests/support-chat.test.cjs tests/a2ui-catalog.test.cjs`
for keyboard behavior, retry identity, source filtering, archive results
and renderer validation. Provider inference, ticket delivery and archive
persistence require their own verified endpoints.

### Published information during outages

Support offers explicit programme, fee and team lookups using the existing
[public read operations](webmcp-published-reads.md). The native
`rea-wp-interactivity-api` and `rea-wp-rest-api` adaptations keep the enabled
topics in the server template. The browser manages expansion, pending requests,
retries and cancellation. The public ability registry enforces publication and
module access on each request. This is ordinary site navigation and grants no
renderer, provider or write permissions.

Only a click or keyboard activation starts a lookup. The selected read omits
credentials, referrer and query text, rejects redirects and renders bounded
literal fields plus approved local paths. Switching topics, sending a request
or clearing chat discards the previous read. An unavailable response stays
visible as an error. Directory results never become chat turns, provider
evidence, tickets or payment offers. An unchanged failed message may reuse
its turn for retry. A typed or edited draft cannot be replaced by a suggestion.

Exercise `tests/browser/support-directory.cjs` with isolated fixtures,
including invalid destinations, disabled campaigns, stale responses and
failure recovery. Test provider retrieval and the directory independently.

### Restored Support links

The server renders current Blog and Campaigns availability on the Support
panel. For fresh and restored replies, support-chat.js validates source
links and navigation actions against the supported first-party destinations
and these flags. An explicit open action must also match a validated link.
A custom menu can omit an enabled destination. Preserve prior answer text.
The destination route checks publication and access when opened. The
browser fixture tests/browser/support-sources.cjs covers hidden modules,
custom menus and rejected destinations.

## Record disclosure and incomplete responses

Issue #167 uses rea-wp-abilities-audit and rea-wp-abilities-verify with
the pinned protocol and custom function boundaries above. The local
details control wraps an already validated snapshot. It is not a renderer
function or a new event sent to PHP. Only the literal records collapse.
Filtered sources and the answer remain outside the disclosure. A fresh
Enterprise response requires a nonblank answer or a supported blog draft
envelope. Missing answers cannot promote a snapshot into a successful
conversation turn. Retry retains the turn identity and any new composer text.
Use tests/browser/a2ui-readonly.cjs to exercise both surfaces at desktop
and phone widths with valid, unavailable, malformed and empty replies.
No provider or catalogue permission changes. Negotiation and lifecycle
coverage are still partial.

### Consultation results (#128)

The read-only card for published_consultation_fees derives the amount from
validated integer minor units and the ISO currency code, followed by the
record duration. Both agent instructions distinguish displayed and stored
units. The response check accepts equivalent symbols and currency codes.
A separate programme sentence can quote a different amount only with a
matching title and amount in the retrieved programme detail. Ambiguous
mixed claims can be rejected. Tests in tests/run.php cover both scopes,
separate evidence, incorrect prices, and the projected card. This changes
no ability grant, public API output, booking status or payment state.

### Direct owner reports (#128, #82)

The existing admin chat POST accepts an explicit report selection with only
`_csrf` and `quick_report`. Admin authentication and CSRF validation precede
dispatch. The controller maps overview, support, appointments and therapy to
four fixed read-only native abilities and sends no user arguments to them.
Campaign access is checked again at invocation. Ticket counts use the same
nonempty message and 16/32-character lowercase hexadecimal ID rules as the
inbox. Older unlinked records are preserved.

The dialog is rendered by the application. It accepts only the expected report,
a bounded scope string, one to five labelled nonnegative integer counts and
the corresponding fixed source path. It discards failed or stale output. It
never renders provider-generated components or registers these private reads
as browser or external MCP tools. Existing chat and journal state is unchanged.
Verify the PHP router with `node tests/browser/cashfree-settings.cjs reports`
and the dialog lifecycle with `node tests/browser/agent-workspace.cjs`.

## Private setup in owner chat (#290 and #291)

The native interactivity and plugin development adaptations
(`rea-wp-interactivity-api` and `rea-wp-plugin-development`) keep local
selection in JavaScript and permission checks, field definitions and writes
on the server. Unlike a model-rendered catalog entry, Secure setup is an
owner-initiated PHP template. The read-only A2UI protocol and model tools
gain no actions. No model output can define a form, credential or URL.

`OwnerIntegrationSetup::cards` maps known providers to presence flags,
instructions and fixed links. `assets/admin-agent.js` handles setup before
sending chat. The owner explicitly posts to the existing CSRF-protected
Integrations handler. Reject stale or cross-provider fields and preserve
the independent Cashfree envelope. Failed reads disable editing.
`CashfreeConnection` probes on explicit request and ties each result to
the saved revision and environment. A connection check creates no order.

Run `node tests/browser/cashfree-settings.cjs cash` for owner boundaries,
credential privacy, stale saves and check results. Run
`node --test tests/remote-collection-contract.cjs` for the authenticated
transport. Live provider and booking acceptance remain separate.

### Shared settings after owner setup

The private setup card and the Integrations editor share the same
SecretService storage revision. Opening the editor before a card save
must make the old editor stale. A blank identifier keeps its value.
The shared form requires explicit confirmation for selected removals.
Only submitted field names and removed field names enter the audit.
The cash browser suite covers missing and stale revisions, unrelated
edits and confirmed removal through the actual admin route.
