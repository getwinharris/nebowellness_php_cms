---
type: doc
title: Public service discovery and assistant guide
description: Canonical crawler responses, publication boundaries and executable checks.
category: docs
---

# Public service discovery and assistant guide

Issue [#201](https://github.com/getwinharris/nebowellness_php_cms/issues/201) extends the existing public discovery contract. Native skills `rea-wp-rest-api` and `rea-wp-patterns` apply to public routing and the read-only CMS document. The pinned REST server and posts controller are recorded in [the manifest](../evidence/manifest.json) under `wp-native-extra` and `wp-source`. Their inventory hashes identify the references. No upstream implementation or parity claim is required for these native projections.

## Public reads

- `/robots.txt` declares the configured canonical sitemap through `SeoService::publicUrl`. It requires no database read. Robots directives do not grant access.
- `/llms.txt` returns a plain-text Markdown directory. `/sitemap.xml` uses the same published URLs. `PublicDiscoveryService::publishedPages` reads strict module flags, enabled published campaigns and articles, and the published CMS listing. Only titles, paths and valid article modification dates enter the projection. Source failures return 503 with a retry interval and no partial index.
- `/ai-assistants` and `/ai-assistants.txt` use the same [guide](../../../../content/ai-assistants.md). The HTML route validates a read-only rich-text section for the native CMS renderer. It never creates or saves a page. Plain text uses canonical links and the protocol version from `McpReadService`. The [MCP contract](mcp-read-transport.md) continues to require a bearer grant and HTTPS POST for published reads.
- The home page advertises the guide, directory and OpenAPI contract through HTTP headers. The public layout links the guide in the footer. Home structured data uses only the names and public URLs of visible practitioners and displayed services. The existing organization schema uses the published profile type. No implied professional verification, availability or payment state is added.

## Verification

Run `./bapXcms ci` and the loopback `node --test tests/remote-collection-contract.cjs` fixture. The fixture checks published and draft records, a later update, a disabled module and an unavailable source. The server smoke suite checks GET and HEAD, content types and Markdown negotiation. Verify the rendered guide, footer, both public hostnames and every advertised link after deployment. Record crawler observations and any independently available URL-only classification with their dates and limitations in #201. Discovery does not establish indexing, ranking, AI citation or the completion of any customer action.

## Published HTTP reads

Issue #202 uses the native `rea-wp-abilities-audit`, `rea-wp-abilities-api`,
`rea-abilities-api-implement`, `rea-wp-abilities-verify` and `rea-wp-rest-api`
workflow. The pinned `wp-source` REST abilities run controller
(`wp-includes/rest-api/endpoints/class-wp-rest-abilities-v1-run-controller.php`,
SHA-256 `e343c9b7f598d4280baea9731364170cb2c01b3437371fa9b6c9ec8a10a415c1`)
checks method, input and permission before execution. The native adaptation
fixes five GET operations in `ProjectMapService::PUBLIC_READS`. An anonymous
caller cannot choose a registry name, supply a role or invoke a write.

| Public GET under `/api/v1/public` | Native operation | Published source |
| --- | --- | --- |
| `/programmes` | `published_programmes` | Up to 30 owner-selected homepage programmes |
| `/programmes/{slug}` | `published_programme_detail` | One exact published campaign, with plain-text detail |
| `/programmes/{slug}/form` | `published_programme_form` | Standard and validated custom questions, required flags, choices and visitor handoff |
| `/practitioners` | `published_practitioners` | Up to 40 visible professional profiles |
| `/consultation-fees` | `published_consultation_fees` | Published display fees and inclusions |

Start with `/openapi.json`. Each GET operation shares input and response
schemas with the native registry and its `x-webmcp` extension. The operation
path fixes the handler. Only the two slug reads accept path parameters.
Disable campaigns to remove all three programme operations from discovery
and deny their direct use. Absent, draft and ambiguous details or forms
return 404. Invalid inputs return 400. Unexpected methods return 405.
The API admits 60 reads per source address per minute, with 429 on exhaustion.
An invalid projection, storage failure or protection failure returns 503.
GET and HEAD do not start a browser session. Rate-limit counters are the
only intended application writes. No customer or owner capability is
conferred by the public catalogue.

`programme_fee_paise` comes from the published campaign payment configuration
in INR paise. Null means online payment is unavailable, with no implication
that a service is free. The separate consultation price list cannot authorize
a payment. No bookable slot inventory is exposed. The visitor follows the
form URL, handles any email verification directly on the site, then submits
an enquiry. Approval, a proposed time and any payment remain separate.
The form read exposes no credentials, submitted values, customer identities,
private schedules, submission token or executable actions.

The loopback remote contract exercises real projections, updated fields,
disabled modules, malformed and missing data, output examples, private-field
exclusions, retries under throttling and unavailable dependencies. Local smoke
checks GET, HEAD, rejected POST and session-free responses through the API
front controller. Anonymous read acceptance does not establish authorized
booking, OTP, account status, slot reservation or payment acceptance.
