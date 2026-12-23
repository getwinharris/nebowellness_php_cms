---
type: doc
title: Scoped MCP published read transport
description: Native request-scoped delegated access and typed read-tool transport.
category: docs
---

# Scoped MCP published reads (#162, #203)

## Reference evidence and protocol pin

The pinned WordPress MCP adapter at f778ba25c166ddfbb17dba2a349f7e23e9008614
separates JSON-RPC decoding, authenticated request context, schema projection,
tool listing and execution. Its decoder requires a single object and preserves
typed request identifiers. HttpSessionValidator checks the authenticated actor
against its protocol session. ToolsHandler distinguishes protocol errors from
tool execution errors. Those are useful boundaries, not a requirement to import
the WordPress runtime or its older stateful transport.

Official MCP revision **2026-07-28**:
- https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http
- https://modelcontextprotocol.io/specification/2026-07-28/server/discover
- https://modelcontextprotocol.io/specification/2026-07-28/server/tools
- https://modelcontextprotocol.io/specification/2026-07-28/schema

The [versioning rules](https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning)
allow a shared endpoint for the current metadata protocol and the
[2025-11-25 initialization lifecycle](https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle).
Both use POST with JSON responses. The [2025-11-25 HTTP binding](https://modelcontextprotocol.io/specification/2025-11-25/basic/transports)
allows the server to omit session IDs. Authentication is independent on every
request, including initialization and notifications. The server offers no OAuth
onboarding, streams, subscriptions, elicitation or external writes.

Native skills `rea-wp-abilities-audit`, `rea-wp-ability-development`,
`rea-wp-abilities-api` and `rea-wp-abilities-verify` guide this transport change.
The pinned adapter’s `Core/McpVersionNegotiator.php` separates revision handling
from the tools handler. Both native paths share the same grant, allowlist,
module checks, input and output contracts and execution code.

## Scope and authorization

McpGrantService issues high-entropy bearer grants to an authorized database
operator, with 1–90 day expiration. MySQL stores a digest, not plaintext.
The CLI lists redacted grants and explicitly revokes them. Token issue requires
a private interactive terminal. No credential is provisioned by deployment.
A browser session, user ID argument, model provider key or MySQL password is
not an MCP credential.

McpController accepts the dedicated /mcp route over HTTPS (only the PHP
loopback development server may use HTTP), validates Origin when present,
and uses no browser session. Each request rechecks the presented grant,
expiry, revocation and scope. Rate limiting is applied before lookup and
per authorized grant. Missing storage fails closed. In explicit
`BAPX_DB_MODE=remote` the configured remoteDB authorizes the request. Use a
separate trusted HTTPS store. In automatic mode the endpoint requires direct
storage so an outage cannot switch grant authorities. Issue grants on the
serving installation with access to that same store.

The external registry explicitly permits eight published site/service
read names, with native module checks. A separately issued owner-reports:read
grant adds dashboard, appointment, inbox, therapy and campaign reads. Campaign
summaries include drafts. Published grants retain their original restriction.
Session context, raw customer records, arbitrary files, SQL and writes are excluded. No second catalogue or domain implementation is created.

McpReadService validates a bounded single JSON-RPC object, correlates IDs,
validates revision-specific headers against the body, and projects native input/output schemas and read-only
annotations. It uses the shared registry for execution and output
validation. Tool failures return isError without successful structured
data. Discovery is private and non-cacheable.

## Operations and acceptance

After deploying the schema, an authorized operator may run:

    ./bapXcms mcp:grants list
    ./bapXcms mcp:grants issue "Trusted client" 30
    ./bapXcms mcp:grants issue-owner-reports "Trusted reporting client" 7
    ./bapXcms mcp:grants revoke GRANT_ID

Issue only with explicit authorization in a private terminal. Put the one-time
grant in the trusted client’s secret store. Configure Streamable HTTP with the
canonical site URL ending in `/mcp` and supply `Authorization: Bearer <grant>`
on every POST. Keep the grant out of command arguments, URLs, source code,
tool inputs and reports. Use a client that can attach custom headers. A browser
session and an OAuth-only connector cannot authenticate here.

Use `Content-Type: application/json` and `Accept: application/json, text/event-stream`.
Send one object per POST. The following examples omit the authentication header.

### Modern client

Set `MCP-Protocol-Version: 2026-07-28` and `Mcp-Method: server/discover`.

```json
{"jsonrpc":"2.0","id":"start","method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":{"name":"Example","version":"1"},"io.modelcontextprotocol/clientCapabilities":{}}}}
```

Use the same metadata on each call. Set `Mcp-Method` to the actual method.
For a tool call, mirror its name in `Mcp-Name`. Missing or contradictory
modern metadata fails validation and cannot activate legacy behavior.

### Initialization-based client

Start without a version header and verify `result.protocolVersion` before continuing.

```json
{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","clientInfo":{"name":"Example","version":"1"},"capabilities":{}}}
```

Include `MCP-Protocol-Version: 2025-11-25` on every subsequent POST.
Send the following messages separately. Expect an empty HTTP 202 for the
notification, followed by a JSON response to each request. Check that the
tool appears in the returned list before sending the final example.

```json
{"jsonrpc":"2.0","method":"notifications/initialized"}
```
```json
{"jsonrpc":"2.0","id":2,"method":"tools/list"}
```
```json
{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"published_consultation_fees","arguments":{}}}
```

Both clients must check the response ID and errors before using
`result.structuredContent`. HTTP 401 indicates a missing or invalid grant.
HTTP 403 indicates an unsafe transport or origin. Honor `Retry-After` on
429 and treat 503 as unavailable. For anonymous published reads use the
GET operations in `/openapi.json`. Public enquiries still require the
visitor’s own consent and verification.

Run `node --test tests/mcp-http.test.cjs tests/public-webmcp.test.cjs` for
the real loopback PHP router and independent non-browser client plus native
Support/WebMCP parity. The earlier direct-engine integration is historical
evidence only. Live authenticated acceptance requires an explicitly authorized
grant and compatible external client. Never issue a live credential just to
verify deployment.
