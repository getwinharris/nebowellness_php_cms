# Public browser tools and delegated reads

Issues #202 and #203 cover discovery across HTTP, browser tools, external MCP and both native chats. This contract covers published reads. No agent can submit an enquiry, book, confirm a time, collect credentials, create an order or inspect a customer's requests through these tools.

## Source and authority

The native skills `rea-wp-abilities-api` and `rea-wp-playground` separate domain permissions from transport and browser evidence. The [pinned MCP source graph](../evidence/wp-mcp.json) records the verified source digests for [RegisterAbilityAsMcpTool](https://github.com/WordPress/mcp-adapter/blob/f778ba25c166ddfbb17dba2a349f7e23e9008614/includes/Domain/Tools/RegisterAbilityAsMcpTool.php), [SchemaTransformer](https://github.com/WordPress/mcp-adapter/blob/f778ba25c166ddfbb17dba2a349f7e23e9008614/includes/Domain/Utils/SchemaTransformer.php) and [AbilityPermissionChecker](https://github.com/WordPress/mcp-adapter/blob/f778ba25c166ddfbb17dba2a349f7e23e9008614/includes/Domain/Utils/AbilityPermissionChecker.php). The adapter projects schemas and checks the underlying ability's permissions. Here NativeAbilityRegistry owns the schema, scope, module check, invocation and bounded result. PublicDiscoveryService projects enabled definitions to OpenAPI. The browser uses these same public HTTP handlers.

| Native name | Anonymous HTTP and WebMCP | External MCP, Support and admin chat |
| --- | --- | --- |
| published_site_identity | GET /api/v1/public/site | Shared read |
| search_clinic_knowledge | GET /api/v1/public/search?query=coaching | Shared read |
| search_articles | GET /api/v1/public/articles/search?query=coaching | Shared read |
| published_programmes | GET /api/v1/public/programmes | Shared read |
| published_programme_detail | GET /api/v1/public/programmes/{slug} | Shared read |
| published_programme_form | GET /api/v1/public/programmes/{slug}/form | Shared read |
| published_practitioners | GET /api/v1/public/practitioners | Shared read |
| published_consultation_fees | GET /api/v1/public/consultation-fees | Shared read |

The programme list follows the published homepage selection. The service directory also links to individual published pages. Resolve the slug from a published programme URL. The form lookup returns /book with empty enquiry fields when central booking is available. Otherwise it describes public questions and the enquiry handoff. A consultation display fee does not create an offer. No tool calculates open slots or claims that an enquiry reserves a time.

## Browser discovery and execution

The public layout loads the deferred adapter on informational templates, including the assistant guide. It excludes account, authentication, chat, payment, administration and error templates. In a supported top-level secure document, [WebMCP registration](https://developer.chrome.com/docs/modern-web-guidance/guides/webmcp/agentic-javascript-tools) reads /openapi.json and checks the precise path, GET operation ID, native name and schema shape before calling `document.modelContext.registerTool`. Where supported, `waitForToolsUntil` signals readiness. Each registration advertises `readOnlyHint`. The browser owns the document lifetime.

Calls take an empty object, a published slug or one public search term matching the schema. Requests always use the current origin, omit credentials and referrers, reject redirects and bypass caches. Only the two search paths accept a query. Never include personal details in public searches. The PHP handler checks the current module and validates the full output. Unexpected response envelopes, unavailable records and transport errors fail the call. Callers should use the public page or assistant guide when discovery fails. Browser support is optional. Normal navigation and the existing enquiry form work without WebMCP.

The [external MCP contract](mcp-read-transport.md) remains separate. POST /mcp checks HTTPS, Origin, limits and a revocable, expiring `published-clinic:read` bearer grant before accepting the pinned request metadata and tools. Neither cookies nor the anonymous HTTP operation list grant access. Both chats receive this public projection through their server-selected role. Only Support receives a trusted session context. Guests get public navigation and signed-in customers may see their own account navigation. Neither model arguments nor a bearer grant can override the current role or choose another customer. An explicit owner report grant adds read-only operations outside the browser. It never grants a browser session.

For explicit programme form questions require an observed `published_programme_form` result from the current model exchange. Give its exact relative `/campaigns/{slug}#campaign-enquiry` link priority in the bounded source list. The visitor enters answers and completes verification on that page. No form answers are accepted by the tool. A2UI can present results without being a prerequisite for execution.

## Direct reads in Support and Enterprise Agent

For #128 and #167, the native guides `rea-wp-interactivity-api` and `rea-wp-abilities-verify` inform the split between server-owned authority and browser state. PHP omits disabled choices. The existing public controller and registry recheck publication and module state for each GET. The shared `chat-directory.js` handles explicit button presses independently of WebMCP registration and model inference. It uses the five directory paths, accepts nested slugs only from validated published list paths and compares each returned URL to the exact selected path. Credentials, query parameters, referrers and chat content stay out of the requests. All output is plain text and approved public links. Only the programme page can collect answers.

Closing a result or changing selection cancels pending reads. A slow response cannot replace a later selection. Empty lists and failed reads have distinct states. Failure offers retry and an ordinary public destination. The private chat session, drafts and model run history are unchanged by directory reads. On /admin/agent and /support, session-webmcp.js projects the server-selected read-only registry using CSRF-protected list and call intents. The admin controller authenticates every owner request. Support ignores browser identity arguments and uses the session’s own navigation. Module and output checks run on every call. No prompt or model response is created by the adapter. Run tests/browser/session-webmcp.cjs with synthetic roles and verify native browser discovery separately.

Run `node tests/browser/chat-tools.cjs` and `node tests/browser/support-directory.cjs` in the approved isolated browser environment. The first exercise uses the native registry fixture results and synthetic PHP chat pages for all three roles. Check each operation, form keyboard focus, offline and missing records, inference outage, stale campaign visibility, disabled modules, anonymous requests and no-script navigation. The second covers rapid switching, invalid paths and responsive Support layouts.

## Verification and remaining boundary

Run `node --test tests/public-webmcp.test.cjs tests/mcp-http.test.cjs tests/agent-failover.test.cjs tests/support-chat.test.cjs`. The isolated PHP fixture exercises discovery, grant denial, module changes, list and call, and compares enabled shared results across guest and signed-in Support, admin chat and HTTP. The isolated model transport checks both chat routes for actual form evidence and rejection of an invented handoff. In a browser with WebMCP available, discover the five tools on a public information page and execute each against synthetic data. Compare the response with the corresponding HTTP GET. Check disabled campaigns, an invalid slug, unsupported browsers, lack of ambient credentials, and the absence of owner or customer tools. Record browser build and feature flags. A simulated registry alone cannot demonstrate native browser support.

Customer actions still require a separately reviewed, customer-bound delegation, secure verification handoff, expiring proposed action, explicit user approval, repeat-safe submit and owner-checked receipt. Keep the existing browser enquiry, staff triage, availability and payment rules authoritative. Never issue a write grant from this read-only contract.
