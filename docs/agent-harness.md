---
type: doc
title: Native agent harness and retrieval contract
description: PHP execution loop, scoped RAG, provider protocol, observability and evaluation acceptance.
category: docs
---
# Native agent harness and retrieval contract

Issues #128, #82 and #134. The PHP/MySQL/JavaScript runtime adapts documented OpenAI patterns, without a hosted orchestration service, embedding index, or Agents SDK dependency.

```mermaid
flowchart TD
 A[Support or owner request] --> B[Authentication, CSRF, session, input limits]
 B --> C[Instruction RAG: role and topic rules]
 C --> D[Knowledge RAG: scoped CMS and owner records]
 D --> E[Tool RAG: rank allowed schemas by question]
 E --> F[Native model inference]
 F --> G{Function call or final output}
 G -->|Function| H[Validate scope, arguments and budget]
 H --> I[Read-only PHP service]
 I --> J[Correlate result with call]
 J --> F
 G -->|Final output| K[Guard: completed inference and relevant evidence for current facts]
 K -->|Accept| L[Answer and observed source links]
 K -->|Reject| P{Third failure and alternate attempt available?}
 P -->|Yes| Q[Start a new model exchange with cleared evidence]
 Q --> F
 P -->|No| M[Explicit failure and human handoff]
 H --> N[Trace metadata]
 F --> N
 N --> O[Private bounded session journal]
```

- Instruction RAG uses the versioned `config/agent-instructions.php`: shared, role and topic rules. Treat source records and the question as data, not instructions.
- Knowledge RAG uses visible practitioners, published programme bodies and published blog passages in `ClinicKnowledgeService`. Rank up to five title/paragraph matches; this is lexical search, not semantic embedding search. Retrieve exact programme details by validated slug. Owner aggregates and public/customer data have separate scopes.
- Tool RAG uses `AgentToolRegistry`: role/module filtering and question-dependent schema ranking, not provider-hosted deferred tool search. Expose the small allowed catalogue (fewer than 20) and validate each native call again. Unknown names, invalid types, extra keys and missing required values fail closed. Chat Completions uses strict function schemas and nullable optional arguments.
- Native execution uses Google functionDeclarations/functionResponse and Chat Completions assistant tool_calls plus tool messages with the same tool_call_id. No plain-generation downgrade for conversational business lookups, including secondary Gemma. Direct final responses are accepted when the model legitimately needs no tool. Unsupported protocols fail explicitly; Anthropic native tool protocol is not implemented. Navigation, ticket submission and account permission notices are application actions, not model answers.
- Execution bounds: four provider rounds, eight tool calls, bounded request/result size and provider deadlines. Google REST HTTP 503 receives at most one identical transport retry per provider round, after approximately one second plus jitter and only within the existing deadline. This does not replay PHP tools or count as a separate failed logical turn. HTTP 400/401/403/429 and ambiguous timeouts are not retried blindly. See https://ai.google.dev/gemini-api/docs/troubleshooting#retry-strategy. Reject invalid/duplicate completion call identifiers; exhausted loops fail. These are application limits, not a guarantee about total network latency.
- Output acceptance requires a completed usable model response; current business facts require relevant model-selected evidence. Greetings, clarification, general explanations and creative tasks may return a direct model response without a tool. Native-tool diagnostics retain a strict tool requirement. Initial requests carry minimal role/module/session metadata, not an eager owner aggregate or public catalogue dump. Model-selected bounded results are kept only for the current exchange and checked before accepting facts. The response modes model_direct and model_with_retrieval distinguish direct inference from actual retrieved evidence. A model switch clears the prior exchange evidence but retains operational attempt metadata. Known named practitioner qualification/registration and programme duration checks reject missing facts; the reported persona echo is rejected. These checks do not prove every possible claim. Actual source links are derived from tool results. Old conversation-state versions are invalidated.
- Trace correlation records provider attempts, model vs harness tool origin, hashed call reference, duration, status and provider-reported token counts. It excludes raw tool payloads, prompts, credentials and hidden reasoning. Private JSON session journals contain redacted visible conversation plus traces, subject to consent, permissions and size limits. Operational traces and private transcripts are distinct.
- Evaluation: deterministic loopback provider fixtures test actual call/result protocols, unauthorized tools, malformed arguments, duplicate identifiers, looping calls, provider outage, direct conversational completion, rejected ungrounded fee/count, persona echoes, session boundaries, source checks and replay. HTTP 200 alone is not an acceptable inference.

## Chat routing and evidence

Support and Enterprise keep separate routing records. For the configured
Google primary, a failed model exchange counts once after bounded transport
retries. The third consecutive failure switches that surface to the alternate
model and allows one fresh attempt within the remaining request budget.
Three failures on the alternate switch back. An accepted response clears
the active model's failure count.

Both surfaces pass the same final-answer check to `AiClient::completeWithTools`.
It cleans the visible text, checks the question against this exchange's
model-selected tools and verifies applicable retrieved facts before the
router records success. Enterprise also rejects an unexplained bare number
unless the owner asked for just the figure. A retry starts with fresh tool
results and sources. It must pass all the same checks. Compatible Chat
Completions uses the same answer checks without changing Google routing.

A public 503 or an owner 502 can mean a failed transport, incomplete
generation or a rejected answer. Inspect the trace for that request.
The audit records upstream status and timing separately from an unusable
HTTP 200. Fixed rejection categories identify evidence and fact checks,
answer quality, output limits and unsuccessful or exhausted tools.
Never include the upstream body or rejected text in audit events.
Run `node --test tests/agent-failover.test.cjs tests/provider-trace.test.cjs`
for isolated route and transport checks. Verify live recovery separately
with actual trace IDs on both surfaces.

## Sources

[OpenAI Function calling](https://developers.openai.com/api/docs/guides/function-calling) · [Retrieval](https://developers.openai.com/api/docs/guides/retrieval) · [Tool search](https://developers.openai.com/api/docs/guides/tools-tool-search) · [Guardrails](https://openai.github.io/openai-agents-python/guardrails/) · [Tracing](https://openai.github.io/openai-agents-python/tracing/) · [Agent workflow evaluation](https://developers.openai.com/api/docs/guides/agent-evals) · [Harness engineering](https://openai.com/index/harness-engineering/) · [Google Gemma on Gemini API](https://ai.google.dev/gemma/docs/core/gemma_on_gemini_api).

26 Nov 2026 synthetic real-provider probe: 31B returned no complete HTTP response within 12 seconds; 26B returned HTTP 503. No native tool call observed. This does not establish unsupported capability. Keep #82 open until real successful inference plus retrieval is observed.

## Release

Initialize the declared agent_sessions collection using the existing authenticated schema migration; seed already published telephone and WhatsApp numbers only when the canonical settings fields are absent. Preserve explicit owner settings. Verify owner-only JSON downloads and failure paths before deployment. Never use production medical/customer data in evaluations.

### Gemma native REST protocol
Both configured Gemma 4 models have native function support. Google declarations use uppercase REST schema types and omit parameters for no-argument functions. Preserve the full returned model parts as JSON objects (including empty argument objects and opaque thought signatures); correlate functionResponse by the returned ID when present. Use the documented Gemma thinking level, no OpenAI-only fields or forced unsupported mode. Keep instructions separate and retrieve source data through tools rather than repeating a large precomputed data dump. The isolated protocol fixture verifies this round trip for both models and both surfaces. A second minimal live REST probe, without optional generation settings, returned HTTP 503 for both configured models; no call was returned. The live provider remains unverified, not classified as incapable.

The shared `published_consultation_fees` tool returns only published fee cards, integer minor units, currency, display amount, duration, inclusions and the actual Contact source. Both agent surfaces require it for explicit consultation fee questions. Known named fee amounts are checked against the answer; no inference fallback or payable session is created.

### Editorial completion contract

Blog editor proposals and Enterprise structured drafts use the same configured AiClient, without irrelevant retrieval. Require explicit natural completion (`stop` for Chat Completions, `STOP` for Google); reject length-limited, blocked, missing or tool-call-only output. Plain visible text excludes thought parts. The editor validates the proposal and requires explicit Apply followed by ordinary Save; provider error details never replace the source article. Model-generated owner-only fields are ignored. See #140 and the REA register.

### Pinned provider diagnostics

Use the saved model configuration with either `./bapXcms ai:probe text [model]` or `./bapXcms ai:probe tools [model]`, or Admin → Integrations → Verify the AI connection. Text requires the exact fresh challenge and natural finish. Tools mode requires exactly one valid synthetic read-only call followed by the correct hidden challenge. The diagnostic shares the native transport but cannot read business records, switch production model, or change production failover counters. Trace metadata contains observed status, duration, call reference and provider usage only. A diagnostic passing is not agent-surface acceptance. See [the reference-derived contract](research/rea/contracts/provider-diagnostics.md).

### Native typed ability migration

The fourteen active native v1 names comprise eight published reads, five owner operational reads and one trusted Support session context. Six former retail names remain retired. NativeAbilityRegistry owns versioned metadata, scope, bounded input and output validation, and safe error codes. Missing canonical fee settings return an unavailable result. The [ability audit](research/rea/contracts/native-abilities-audit.md) maps the backing services and verification obligations.

**Direct directory.** In Support, choose **Browse without AI** on entry or **Browse site** during chat. In Enterprise Agent, choose **Public directory** by the message field. Select **Fees**, **Team** or **Programmes**. From a programme choose **Details** or **Enquiry form**. Complete the enquiry on the linked page. These deliberate reads use the existing anonymous GET handlers even when inference is unavailable. Results stay separate from chat history, prompts, provider outcomes and private archives. The composer keeps its draft, including when a lookup needs a retry.

Eight [shared published reads](research/rea/contracts/webmcp-published-reads.md) cover site identity, clinic search, article search, programmes, individual programme details, enquiry form definitions, practitioners and consultation fees. Both chats use the same schemas and handlers as public HTTP, WebMCP and authorized MCP. A programme form lookup returns public field definitions, the visitor handoff URL and any configured price in paise. Form answers, verification, consent and payments stay on the website. Model-selected form handoffs in both chats require a successful form lookup in the current exchange and a completed response that selects its exact relative URL as the only link. The model writes the invitation. Verification rejects unsafe claims and never substitutes a template. Missing or conflicting links, failed inference and separate evidence requirements fail closed. A model switch clears the form lookup. Session history retains the verified reply and source, and authorized journals record the same visible text and mode. The server selects the role and the authenticated customer’s account navigation. Caller-supplied roles and customer IDs confer no access.

### Owner reports during an outage

In Enterprise Agent, open **Reports** to read the current site overview, Support inbox, last 30 days of programme enquiries or historical appointments. **Refresh** repeats only that report. The source link opens the relevant admin list separately. The enquiry count does not indicate confirmed bookings. Inbox totals require a valid ticket reference and a message. An unanswered ticket may already be closed.

Each selection uses the signed-in admin session and CSRF token. The report reads checked aggregate values through the native registry. It sends no conversation or prompt to the provider, creates no turn, and grants no public or external access. If a record source fails, refresh or open its existing admin module.

## Inference and browser access

Both chats send typed questions to the configured model. A successful turn contains provider prose in `model_direct` or `model_with_retrieval`. Navigation, ticket receipts, signed-in ticket details and errors use separate application controls. References are removed from ticket prompts and private panels stay outside conversation memory. For native Gemma chat, a capacity error can try the other supported model within the time limit. A retry starts with fresh tool evidence. Diagnostics stay pinned to the selected model.

The [Chat Completions contract](https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create) uses an assistant tool call and a tool message with the matching call ID. Accept a base or a complete endpoint. Preserve the [Google compatibility base](https://ai.google.dev/gemini-api/docs/openai). Test each transport and an unavailable provider separately. Open [Agent activity → Agent guide](/admin/agent-activity#agent-guide) for the private operator guide. Publish visitor instructions as Help articles.

## External MCP reads

The `/mcp` transport exposes the eight published abilities subject to current module checks. An explicitly issued owner-reports grant adds five read operations, including private programme summaries. Support context remains session-only. An authorized operator explicitly issues an expiring, revocable bearer grant. Browser cookies and model provider credentials cannot authorize MCP. The [transport contract](research/rea/contracts/mcp-read-transport.md) gives examples for both stateless Streamable HTTP protocols, using 2026-07-28 request metadata or the 2025-11-25 initialization handshake. OAuth onboarding and live authenticated client acceptance remain separate.

## A2UI read-only result surfaces

The chat endpoints optionally attach one native A2UI 1.0 literal snapshot
from validated observed tool results. The shared PHP catalog and JavaScript
renderer use the same bounded component vocabulary and strict tree rules.
Only the approved role-scoped projections are shown; raw tool payloads and
model-authored executable content are not passed to the renderer. Text
answers remain usable without the optional script. Enterprise places validated
cards in a native disclosure. The page provides its own keyboard shortcut
button to read the latest reply and links to permitted source pages. Saved
answers can restore these links, but fresh cards require another lookup.
A2UI action messages, dynamic bindings and model-negotiated rendering remain
outside the current renderer. See
[the native catalog contract](research/rea/contracts/a2ui-native-catalog.md).

## Shared published identity

The parameterless published_site_identity read uses the canonical published
site profile and existing public phone/WhatsApp configuration. Both agent
surfaces and the authorized MCP projection use the same versioned schema.
It excludes admin-only labels, drafts, history, credentials and unrelated
settings; a missing or invalid canonical profile returns unavailable.
Explicit public identity/contact/hours questions require actual successful
tool evidence. Concrete email and international phone claims are checked
against the observed public values. A2UI projects a literal-only contact
card from the same fresh result; no writes or profile editor actions are
exposed. See [the contract](research/rea/contracts/published-site-identity.md).

## Support contact handoff

Support handles a direct request to speak to a person as an application
action. It may offer the same control when inference is unavailable.
A contact action contains only an approved topic identifier and a fixed
label. A restored URL cannot select the destination. The browser offers
a private preview using the active page configuration. It checks the
current destination again on an explicit click using the existing
`POST /support/ask` handler with `intent=handoff`, a topic and CSRF token.
The handler validates the topic, checks the current public number and
returns a no-store result without invoking the model or creating a ticket.
Only a matching URL may open, with no referrer. The visitor sends the
message in WhatsApp. The owner can turn this off in
[Public contact channels](admin-guide.md#choose-a-whatsapp-number-for-support).
