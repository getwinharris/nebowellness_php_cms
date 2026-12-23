### Where to find published information

Start with the [public directory](/llms.txt) and [sitemap](/sitemap.xml). Request the [homepage](/) with `Accept: text/markdown` for a concise overview. The [OpenAPI description](/openapi.json) lists the available public HTTP reads. Follow published links and cite the page that supports each answer. If information is missing, use the [contact form](/contact#contact-form).

For help using chat and checking sources, read [How to use Support](/blog/how-to-use-support).

### Service details

Read the GET operations in the [OpenAPI description](/openapi.json) without a login. When programmes are enabled, use the final segment of a programme URL as its slug. The detail and form operations return published information only. Follow the form link for visitor verification and consent. No public operation accepts personal data, reserves a time or initiates payment.

### Enquiries and appointments

Visitors can review a service and send their own enquiry. Opening a link or sending an enquiry does not confirm availability, an appointment or a payment. Do not collect passwords, verification codes, payment details or sensitive health information. Let the visitor complete authentication, consent and any required payment directly on the site.

### Connecting without a browser

For anonymous reads, use the GET operations in the [OpenAPI description](/openapi.json). For example, [consultation fees](/api/v1/public/consultation-fees) returns published display prices. WebMCP is optional.

For an authorized MCP client, choose Streamable HTTP and configure `{{mcp_url}}` as the HTTPS endpoint. Request a separate, expiring bearer grant from the site operator. Store it in the client’s secret manager and send it in the `Authorization` header using the `Bearer` scheme on every POST. Keep credentials out of URLs, prompts and tool arguments. A website login or a client that only supports OAuth cannot provide this grant.

Send one JSON-RPC message per POST with `Content-Type: application/json` and `Accept: application/json, text/event-stream`. GET does not list tools.

- For `{{mcp_version}}`, start with `server/discover`. Send `MCP-Protocol-Version` and a matching `Mcp-Method` header on each request. Include `Mcp-Name` for `tools/call`. In `params._meta` supply the same protocol version, client name and version, and capabilities using the `io.modelcontextprotocol/` keys `protocolVersion`, `clientInfo` and `clientCapabilities`.
- For `{{mcp_legacy_version}}`, send `initialize` with the protocol version, client information and capabilities. Check the negotiated version, then send `notifications/initialized` without an ID. Include `MCP-Protocol-Version: {{mcp_legacy_version}}` on every POST after initialization. The server issues no session cookie or session ID.

Use `tools/list` to inspect current tools and their schemas. For example, if listed, call `published_consultation_fees` through `tools/call` with an empty arguments object. For a programme enquiry, pass its published slug to `published_programme_form` and direct the visitor to the returned form link. A public read grant covers published information only. If the grant is missing or expired, use the public GET operations above. MCP cannot read customer records, book appointments, confirm payments or change the site.
