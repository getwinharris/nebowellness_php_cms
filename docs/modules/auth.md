---
type: doc
title: Auth Module
description: Owns login, registration, logout, Google OAuth, password reset, and admin session handling.
category: module
---
# Auth Module

Owns login, registration, logout, Google OAuth, password reset, and admin session handling.

Main files: `AuthController.php`, `AuthService.php`, `EnvService.php`, `PublicController.php`, public auth templates.

## Login

- Single unified login page (`/login`) serving admin and customer roles.
- Role-based redirect after authentication:
  - **admin** → `/admin`
  - **customer** → `/account/dashboard`, which currently opens therapy requests
- Admin credentials managed via `EnvService` through the remoteDB `settings` collection (editable via Admin → Settings).

## Google OAuth

- Button appears only when `google_client_id` and `google_client_secret` are configured in Admin → Integrations.
- Uses the `openid email` scopes.
- Callback redirects based on user role (same as loginPost).
- Use the exact callback displayed in Integrations for this installation. See [Google customer sign-in](google-oauth.md).

## Returning to a programme

From a published enquiry, Sign in carries only a programme slug. The login and
registration pages show the selected title and link back to the enquiry.
Password retries keep the selection with that form, including across tabs.
Google keeps it in the local one-time attempt. The callback ignores arbitrary
return paths and programme parameters supplied by the provider.

After customer authentication, the server rechecks the module and resolves a
unique published programme. A missing, ambiguous or unavailable destination
uses the normal account landing page or home after registration. An owner still
goes to the admin dashboard. The return link neither stores unfinished answers
nor submits the enquiry or creates a payment.

## Registration

- Public registration creates `customer` role users only.
- Historical service records are owner-only; public consultation booking is retired.
- Private routes redirect guests to `/login`.

## Data Storage

- Users and addresses are stored in remoteDB through `DatabaseService`.
- Schema defined in `storage/schema/collections.php`.
