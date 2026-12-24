---
type: doc
title: Integrations
description: Route /admin/integrations - manage Cashfree, agent models, email, sign-in, reporting and other connections.
category: page
---
# Admin Integrations

Route: `/admin/integrations`

Controller: `AdminController@integrations`

## Find a connection

Open **Integrations** and choose a connection in the side menu or the **Manage** list on smaller screens. Payment settings open first. Bookmarks such as `/admin/integrations#mail-settings` select a specific section. With scripts disabled the complete forms appear in document order.

| Task | Where to go |
| --- | --- |
| Review the live or sandbox credential status | Cashfree payments |
| Change the model shared by customer support and the owner agent | AI model, then AI diagnostic |
| Configure SMTP and check delivery | Outgoing email, then Test email and Email Outbox |
| Set up Google authentication or reporting | Google sign-in or Google reporting |
| Check speed reports, measurement or metadata | PageSpeed Insights, Audience measurement or Search and sharing |
| Review other stored credentials | Razorpay orders, Stripe credentials or WebRTC credentials |

## Save and check

**Cashfree saves separately.** A saved indicator means the pair is stored. Blank write-only inputs are expected after reload. Run the storage check before configuring a new installation. Checking the saved connection creates no payment. It cannot verify settlement. Use Campaign Pages to explicitly enable payments and set the price on each paid programme. If the menu is missing, check **Settings → Site modules**.

Other connections share one form. Switching sections keeps edits until you leave the page. Review the list of edited sections and any credential removals before saving. Save before running a diagnostic or sending a test email, as these submit separate forms. Verify inbox delivery separately.

Secrets belong in the installation’s private remoteDB secrets collection. Leave a write-only input blank to retain its value. Blank tracking and reporting identifiers also keep their saved values. If you need to remove a saved value, use the control for that connection.

- For the Google reporting service account, open **Google reporting** and select **Disconnect reports and remove the stored key**.
- For other credentials and identifiers, clear any visible text in the relevant section and select the field under **Remove saved credentials**.

Confirm your selection and choose **Save Integrations**. If another tab has saved changes, reload before editing again. Removing a credential from the site leaves the provider key active. Never put secrets in source files, documentation, browser captures or `.env`.
