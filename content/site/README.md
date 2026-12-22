# Installation content

Set `APP_URL` to this installation’s public origin before setting up articles or email. Only the exact configured hosts `nebowellness.com` and `www.nebowellness.com` use the bundled reference documents in `content/blog/` and `content/legal/`. Requests cannot select a different collection by sending a Host header. An unset URL defaults to `http://localhost` for local setup.

## Before publication

1. Replace the notices in `legal/terms.md` and `legal/privacy.md` with the owner’s approved documents. Start with a Markdown H1 or supply a YAML frontmatter title. Check the rendered pages at `/terms` and `/privacy`, including the built-in support and measurement notices. The starter notices make no legal commitments.
2. Publish the site profile and confirm the public name, contact address, logo and domain in a test email. If there is no public email address, the email footer links to `/contact`.
3. Use the owner’s blog editor to add categories and articles. It writes `blog/categories.yaml` and `blog/posts/*.md` here. Keep the empty posts directory in source control so a fresh installation has a readable journal. Verify publication dates and preview drafts before release.

Back up these files before replacing a deployment. Keep article revision history outside the served directory, under the installation parent in a private `.bapxcms-blog-history-*` directory. The reference deployment and the installation use separate history directories. Changing the configured host between those modes selects different content and does not migrate files. Keep owner changes under the installation’s own revision and backup procedures.
