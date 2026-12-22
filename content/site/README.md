# Installation content

Set `APP_URL` to this installation’s public origin before setting up articles or email. A clean export keeps `config/independent-site` and always uses this content directory. In the reference repository, only the exact configured hosts `nebowellness.com` and `www.nebowellness.com` use the bundled reference documents in `content/blog/` and `content/legal/`. Requests cannot select a different collection by sending a Host header. An unset URL defaults to `http://localhost` for local setup.

## Before publication

1. Replace the notices in `legal/terms.md` and `legal/privacy.md` with the owner’s approved documents. Start with a Markdown H1 or supply a YAML frontmatter title. Check the rendered pages at `/terms` and `/privacy`, including the built-in support and measurement notices. The starter notices make no legal commitments.
2. Publish the site profile and confirm the public name, contact address, logo and domain in a test email. If there is no public email address, the email footer links to `/contact`.
3. Add articles in the owner’s blog editor. It writes `blog/posts/*.md` here. Keep the empty posts directory in source control so a fresh installation has a readable journal. Verify publication dates and preview drafts before release.
4. The editor selects existing categories. To offer categories, maintain `content/site/blog/categories.yaml` in this installation. Give each category a stable slug and label. Include `help` for customer guides.

```yaml
categories:
  - slug: updates
    name: Practice updates
  - slug: help
    name: Visitor guides
```

## Check the active collection

Run `./bapXcms read blog` and `./bapXcms read docs` from the project root with the web editor’s configured `APP_URL`. The first lists articles including drafts. The second lists entries whose frontmatter category is `help`. Use `read blog <slug>` for the article summary and Markdown or `read docs <slug>` for the complete guide source. The `doc` alias also works. These commands can print unpublished material.

Use `write blog [slug]` for articles and `write docs [slug]` for guides. Omit the slug to create an entry. A missing slug on a named read or an unavailable posts directory returns an error. If a command shows the wrong collection, check the installation directory and configured origin before editing. Changing the origin does not move files.

Back up these files before replacing a deployment. Keep article revision history outside the served directory, under the installation parent in a private `.bapxcms-blog-history-*` directory. The reference deployment and the installation use separate history directories. Changing the configured host between those modes selects different content and does not migrate files. Keep owner changes under the installation’s own revision and backup procedures.

Test and appointment email subjects use the published site name. An unpublished
site uses a neutral subject. Article drafts ask for service content without
inserting an installation name. Verify independent names, metadata, messages
and draft isolation with `node --test tests/site-profile.test.cjs`.
