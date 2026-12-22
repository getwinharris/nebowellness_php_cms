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
