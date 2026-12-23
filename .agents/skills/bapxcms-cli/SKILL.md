---
name: bapxcms-cli
description: Use when running or changing the repository-owned bapXcms CLI, including orientation, validation, maps, knowledge indexes, schema, database, logs, blogs, images, and development-user commands.
---

# bapXcms CLI

Treat `./bapXcms help` and the dispatch in `cli/bapXcms` as executable evidence.
Do not infer a command from old documentation. Normal coding tools and plain Git
remain valid; the CLI is for project-owned workflows, not a wrapper requirement for
every filesystem or Git operation.

## Orientation and query workflow

```bash
./bapXcms help
./bapXcms map
./bapXcms schema list
./bapXcms route:list
./bapXcms skills
./bapXcms status
./bapXcms understand
```

Read `.agents/index.yaml` discovery and query it narrowly. Use `docs/project-index.json` for
existence, `.agents/map.mmd` for wiring, original files for truth, and `/remotedb` for live
admin-editable values.

## Validation and generated artifacts

Compare the `menus` inventory in `docs/project-index.json` with the GET registry and the rendered menus by role. Run `./bapXcms update` twice and compare generated files for drift. The test suite checks route and node uniqueness, edge endpoints, duplicate labelled links and menu coverage. Trace reported gaps to the handler or caller before changing their classification.

```bash
./bapXcms lint path/to/changed.php
./bapXcms test
./bapXcms rea status
./bapXcms rea skills
./bapXcms rea skill rea-wp-abilities-audit
./bapXcms rea skills-check
./bapXcms release:identity
./bapXcms ai:probe text
./bapXcms ai:probe tools
./bapXcms release:verify https://your-authorized-host.example
./bapXcms rea check
./bapXcms update
./bapXcms ci
./bapXcms index
./bapXcms docsmap
./bapXcms codemap
```

`update` regenerates the REA progress report, committed maps and indexes; `ci` checks drift. Never hand-edit
generated maps or `.agents/index.yaml`.

The tracked index uses the lowercase route `/remotedb`. Keep host configuration
out of generated discovery guidance. When changing the generator, compare its
output under two synthetic `APP_URL` and `BAPX_REMOTE_DB_URL` pairs. Run
`./bapXcms update` followed by `./bapXcms ci` in a configured checkout and
a clean export. Both must keep the index byte-identical.

The two developer artifacts are written only to `.agents/map.mmd` and
`.agents/index.yaml` by default. The direct PHP generators accept an explicit
alternate output for verification. The CLI's map/index/update/CI commands use
the private canonical paths; the docs map and project index remain in docs/.
GitHub issues, not the retired local task/objective commands, track all work.

## Content, database and operations

```bash
./bapXcms read blog [slug]
./bapXcms write blog [slug]
./bapXcms read docs [slug]
./bapXcms write docs [slug]
./bapXcms blog:image <slug> <image> [options]
./bapXcms db query <collection> [filters]
./bapXcms db find <collection> <id>
./bapXcms db init
./bapXcms db status
./bapXcms logs [--limit N]
./bapXcms dev:user [--dry-run]
```

Use the same installation directory and `APP_URL` as the web editor.
`SiteProfileService::contentPath('blog/posts')` selects `content/site/blog/posts`
for independent installs. Only the reference repository uses `content/blog/posts` for its two configured reference hosts.
Read and write through `BlogService`. `docs` and its alias `doc` select the
`help` category. Operator reads include drafts. Never fall back to bundled
articles when an independent source is empty or unavailable. Check named and
list reads against the real writers with `node --test tests/blog-cli-installation.test.cjs`.
The knowledge index follows the source package independently of the configured origin.

Admin-editable service records use
the authorized remoteDB contract. `db list` and `schema list` are offline.
Remote requests require the installation's configured endpoint and connection
password. `db status` skips the direct probe in explicit remote mode.
`db init` and its compatibility alias `db sync` initialize the schema on the
direct serving connection. They do not import records or create an owner.
Never run these mutations as a fork readiness test.

## Scope

There is no `bapXcms tui` or application-agent CLI. The two application agents are
the customer support and owner/admin web surfaces. User attachments and web QA use
the active coding client's explicit tools and paths, outside this application CLI.

## Testing

For a CLI change, compare `./bapXcms help` with the dispatch and target file, execute
the smallest safe command, then run `./bapXcms ci`. Never print environment files,
credentials, secret values or customer records.

## Keeping this skill current

Update this skill when help, dispatch, an implementation file, or the binding
contract changes. A help entry without an implementation is a gap, not a feature.

## Independent source validation

Use `./bapXcms export:site <new-directory>` at a reviewed commit. The command
uses committed source, skips operator settings, and requires an unused path
outside the checkout. Keep the exported `config/independent-site` marker.
Run `bash tests/verify-independent-site.sh` to check the package inventory,
empty media and journal, inactive reference defaults, fresh repository and
isolated CI. The script creates and removes only a disposable export. A plain
`git archive` retains bundled material and is a separate source-history check.

Verify a reviewed export from a fresh initial commit without any host
configuration. Run `./bapXcms ci` with no inherited database environment.
The standard validation commands select isolated test mode before loading
operator files. Keep the separate remoteDB contract suite on loopback.
Release identity verification requires an actual Git revision.
