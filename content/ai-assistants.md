### Where to find published information

Start with the [public directory](/llms.txt) and [sitemap](/sitemap.xml). Request the [homepage](/) with `Accept: text/markdown` for a concise overview. The [OpenAPI description](/openapi.json) lists the available public HTTP reads. Follow published links and cite the page that supports each answer. If information is missing, use the [contact form](/contact#contact-form).

### Service details

Read the GET operations in the [OpenAPI description](/openapi.json) without a login. When programmes are enabled, use the final segment of a programme URL as its slug. The detail and form operations return published information only. Follow the form link for visitor verification and consent. No public operation accepts personal data, reserves a time or initiates payment.

### Enquiries and appointments

Visitors can review a service and send their own enquiry. Opening a link or sending an enquiry does not confirm availability, an appointment or a payment. Do not collect passwords, verification codes, payment details or sensitive health information. Let the visitor complete authentication, consent and any required payment directly on the site.

### Authorized MCP clients

The MCP endpoint accepts HTTPS POST requests at `{{mcp_url}}`. GET requests do not list tools. A separate, unexpired bearer grant from the operator is required for every request. A website sign-in does not authorize an MCP client.

Send JSON-RPC with `Content-Type: application/json` and `Accept: application/json, text/event-stream`. Use `MCP-Protocol-Version: {{mcp_version}}` and an `MCP-Method` header matching the method. Include the same protocol version, client name, version and capabilities under `params._meta` using the `io.modelcontextprotocol/` keys `protocolVersion`, `clientInfo` and `clientCapabilities`.

Start with `server/discover`, then use `tools/list`. For `tools/call`, include the matching `MCP-Name` header. Available tools read published content only. They cannot access private records, create bookings, confirm payments or change the site.
