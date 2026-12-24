---
type: doc
title: Pinned provider diagnostic contract
description: Native text and function round-trip checks derived from reference implementation and provider wire contracts.
category: docs
---

# Component contract: provider diagnostics (completion-08, issue #82)

## Reference evidence

Read-only bapXphpAiBackend revision
17aa4c632b39e80b52c82b30170bc2e84d52a71b.
The reference files were read from that exact Git tree, not the moving local branch.

- app/Services/AiClient.php (SHA-256 de33c42526207ef46ad6870ed9c33b9b2c458543def4d873b73266aeb11f986f):
  probeTargets/probePlan select one configured connection/model; probeSucceeded
  requires an exact answer and a real tool call in tools mode. probe creates a
  random value available only from the synthetic function result, then inspects
  the final answer and observed timings.
- app/Services/AiProviderHealthService.php (SHA-256
  74cbeda3afa176020abc92b2227c32397aea748c76fe9dc3dc4106eb7450b540):
  distinguishes provider observations and credential/model-scoped cooldowns
  from business data or proof of health. Adapt HTTP 429 pauses to the native routing rows.
  Broader provider health discovery remains separate.

Compare OpenAI's Chat Completions function calling and Google Gemma native
function declarations/response envelopes (manifest sources openai-chat,
openai-tools and gemma). These are reference source and protocol evidence,
not proof that either remote provider is currently reachable.

## Ownership and execution

Nebo keeps its existing production routing, key storage and actor-scoped
business tool registry. The diagnostic uses the same private provider
transport and continuation methods through ModelToolSet. ProviderProbeTools
has no database, account, or business context; it exposes only the
parameterless connection_probe function. No diagnostic changes the production
failure counters or pauses. Select only the saved model, the native Gemma
alternate or a configured OpenRouter Free diagnostic.

1. AdminController::testAi validates admin session and CSRF, then accepts
   the saved model choice and text/tools mode. CLI uses the same AiClient::probe.
2. Resolve the saved connection and pin one authorized model. Reject invalid
   selection and unsupported protocol before any network request.
3. Generate a fresh challenge. Text mode sends it in the prompt; tools mode
   only reveals it through the successful synthetic function. Native protocols
   preserve tool call IDs and required message envelopes.
4. Text requires an explicitly completed natural finish and exact visible
   challenge. Tools requires one valid observed model-origin call, completed
   final inference, and exact hidden challenge. Unknown/malformed/repeated calls,
   no tool, refusal, length limit, missing finish, and incorrect answer fail.
5. Return bounded observed trace metadata and safe outcome categories. Never
   persist or display raw provider error bodies, keys, prompts, challenge values,
   tool payloads or reasoning. Admin audit events are distinct from agent runs.

A text challenge proves the configured endpoint returned the expected fresh
visible response; it is not proof of intelligence or of every business answer.
A synthetic tool challenge proves that isolated transport/continuation contract,
not actual permissions/retrieval/business facts on either live agent surface.
Provider outage does not establish unsupported model capability.

## Chat acceptance and routing (#82, completion-03, harness-09)

A diagnostic challenge and an ordinary chat answer have different acceptance
criteria. Chat routes supply their final-answer checks to the shared client.
Check each exchange before applying the configured failure threshold.
Use a fresh tool context for each alternate. A rejected answer increments the
active model's counter even if transport returned HTTP 200. Keep the trace
status, attach only a fixed rejection category and clear prior tool evidence
on a switch. Direct greetings can pass without a lookup. A current programme
question needs observed evidence belonging to the same exchange.

The route fixture in `tests/agent-failover.test.cjs` runs both controllers
against an in-memory routing collection and a loopback provider. Verify
the first two failures, switching in both directions, fresh evidence on a
retry, discarded earlier sources, wrong retrieved facts, a truncated final
answer, a transient retry counted once and unchanged compatible routing.
The checks exercise the application policy. They cannot determine the
cause of an individual hosted 503 without the matching operational trace.

## Acceptance

- tests/ai-probe.test.cjs reproduces the old false success on HTTP 200 wrong
  output, then verifies native Chat Completions and Google text and tool round
  trips, actual challenge correlation, invalid/missing finish, wrong/unknown
  tools, malformed arguments, provider errors, target allowlisting and no raw
  secrets. It calls the real PHP CLI and POST controller, with a loopback
  provider and test-mode DB.
- tests/fixtures/ai-probe-route.php verifies guest/customer/CSRF denial before
  provider dispatch. Invalid form shapes never reach a provider.
- tests/browser/ai-probe.cjs renders the actual integration view with synthetic
  results in isolated Chrome at desktop and mobile widths; it verifies the
  selected model/mode POST and failure state. It is not live owner authentication.
- Live provider acceptance uses the saved configuration, with exact text and
  tools diagnostics for each available model. Record actual trace outcomes;
  follow with release source verification and live agent questions separately.

## Configurable rotation and quota recovery (#82)

Use the native rea-wp-abilities-verify checks. The revision-protected
Integrations form saves the policy in encrypted settings. Native Google
31B starts the chain, then 26B, then optionally
[OpenRouter Free](https://openrouter.ai/openrouter/free). Primary-only
and Google-only modes restrict the chain. Other primary providers retain
their own transport. Resolve the OpenRouter vault key at runtime or use
the saved write-only key. Send it only to the fixed OpenRouter endpoint
and request [data collection denial](https://openrouter.ai/docs/guides/routing/provider-selection).
The router alias identifies the route. It cannot establish the underlying model.

AiModelRouter tracks consecutive failures independently by chat, with a
default of three and range 1–10. A verified answer clears the streak.
A [429](https://openrouter.ai/docs/api/reference/errors-and-debugging)
immediately skips the model for both chats. Use the longer of the configured
pause (default 60 seconds, range 1–86400) and Retry-After (seconds or date,
bounded to seven days). Restore eligibility at expiry. A 5xx or transport
failure can try the next route immediately within the same budget. Never
visit a route twice in a turn. Exhaustion returns an unavailable status.

Optional counters and Unix expiry fields live in existing ai_model_state
records. Initialize absent rows conditionally. On revision conflicts,
invalidate stale reads and preserve concurrent pauses. Roll back routing
by selecting Google only or primary only. No table migration is needed.
Exercise tests/remote-collection-contract.cjs, tests/agent-failover.test.cjs,
tests/fixtures/integration-secrets.php and tests/browser/owner-focus.cjs.
Measure hosted recovery separately without deliberately exceeding production quotas.

## Conversational inference and failure follow-ups

Issues #82 and #128 use the native rea-wp-abilities-verify checks. The two
controllers share AiClient and AgentToolRegistry. Apply the
[function call loop](https://developers.openai.com/api/docs/guides/function-calling)
and [retrieval principles](https://developers.openai.com/api/docs/guides/retrieval)
to existing provider transports and ranked, published local passages. Tool
results have to reach the model for synthesis. A lookup alone cannot answer.
Search preserves combining marks and includes bounded Han pairs. An empty
knowledge search cannot satisfy a required published-record lookup.

Follow [Google provider troubleshooting](https://ai.google.dev/gemini-api/docs/troubleshooting)
for capacity failures. The native Google chat path allows a second exchange
after HTTP 503 within the 29-second budget, up to 20 seconds per exchange.
If three models start eligible, divide the remaining whole seconds across
the untried models before each exchange. A fast 429 or 503 leaves unused
time for the remaining providers. Keep the existing limits when one or two
models start eligible. The stalled-connection test in tests/agent-failover.test.cjs
checks that a real first timeout and a fast second 503 leave time for tools on
the third model.
When no alternate remains, a 503 permits one transport retry of the same
HTTP request inside that exchange deadline. It never repeats PHP tools or
counts the transport retry as another failed turn. Each new model exchange
resets evidence and identifies its own model. Both transports
must finish the final answer explicitly. Only server-verified model turns
may be rendered as replies. A failed request contributes a fixed status to
the next turn within the existing private session, never a quoted failed
prompt, invented answer or tool result. New chat and identity changes reset it.

Run tests/agent-failover.test.cjs, tests/provider-trace.test.cjs, tests/run.php,
tests/support-chat.test.cjs and tests/browser/a2ui-readonly.cjs. Confirm real
provider diagnostics separately. No extra data store or hosted search index.
