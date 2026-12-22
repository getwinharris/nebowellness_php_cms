---
type: doc
title: Architecture
description: PHP-rendered public, account, and admin templates in views/ with shared CSS and small inline enhancement scripts.
category: docs
---
# Architecture

## Frontend

- PHP-rendered public, account, and admin templates in `views/`.
- Shared styles in `assets/css/band.css` and deferred browser behavior under `assets/`.
- Known public routes are dispatched by `index.php` into PHP controllers.
- Unknown routes render the PHP 404 page with `HTTP 404`. There is no SPA fallback.

## Backend

- PHP controllers in `app/Controllers/` render pages and handle form posts.
- The generated route inventory identifies active JSON operations and retired redirects.
- Business logic lives in services under `app/Services/`.
- Route and dependency documentation is generated from `app/Services/ProjectMapService.php`.

## Data Persistence

- MySQL is the primary runtime data store, accessed through `DatabaseService`.
- Collection schema lives in `storage/schema/collections.php`. Data is stored in MySQL tables (not JSON files).
- Business records use the existing hosted remoteDB contract. The serving host uses its existing backing store. Development can use `BAPX_DB_MODE=remote` with an explicitly separate `BAPX_REMOTE_DB_URL`. Never replicate production records locally.
- `BlogService` uses Markdown with YAML frontmatter. `SiteProfileService::contentPath('blog/posts')` selects the same [installation content](../content/site/README.md) for the editor and CLI readers and writers.
- Media metadata lives in MySQL `media_files` collection.
- `AgentContextService` builds safe user-specific context for the support/model assistant.

## Current Data Flow

1. `index.php` routes public, account, review, and admin paths into the PHP router.
2. Controllers load data through services and render templates.
3. Forms submit to PHP controllers for enquiries, service requests and account workflows.
4. Admin forms update MySQL-backed resources through services.
5. Public discovery uses the published profile and scoped service data. See `docs/project-index.json` for registered routes.

## File Structure

```text
api/                    PHP API entry point
app/
  Controllers/          Page and form controllers
  Services/             Business logic and MySQL persistence
  Router.php            Route dispatcher
assets/
  css/                  Shared stylesheets
cli/                    bapXcms CLI entry point and helper scripts
content/site/blog/posts/ Installation articles and customer guides
content/blog/posts/      Nebo reference articles and customer guides
docs/                   Project, module, and deployment docs
storage/schema/         MySQL schema contract (collections.php)
views/
  public/               Customer-facing PHP templates
  account/              Signed-in customer pages
  admin/                Owner/admin pages
  layouts/              Shared layouts
```
