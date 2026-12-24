# Owner workspace

The owner role check in AdminController precedes every HTML and JSON read.
The activity page uses the existing audit reports. It does not add a chat surface
or change model permissions.

## Business reporting

The Site Kit Analytics 4 reference in `sitekit-02` binds a selected property
to a report. The native `rea-wp-performance` adaptation keeps that choice in
Integrations. The initial dashboard uses cached totals or a separate load link.
The optional GET requests views, active users and sessions using [GA4 metrics](https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema)
for the selected dates and web platform. It sends no booking or ticket data.
The session cache expires after 30 minutes. Stale results must match the same
property and dates. Missing credentials, access denial, outages and empty reports
have distinct states. GA4 interprets date labels in the property's time zone.

### Owner consent and programme reports

Issues #58, #65, #125 and #282 use rea-wp-performance and rea-wp-patterns.
The pinned Site Kit 1.192.0 authentication reference in sitekit-files
(includes/Core/Authentication/Authentication.php) identifies the connection
boundary. The native implementation follows Google's
[web server authorization flow](https://developers.google.com/identity/protocols/oauth2/web-server).
A CSRF-protected owner action starts a separate Analytics read grant. The
registered callback binds single-use state, PKCE, owner and settings revision,
then verifies the selected property before saving the refresh credential
through SecretService. Customer login and Search Console grants remain separate.
Removing a local grant does not revoke the Google account permission.

PageMetricsService issues expiring session tickets on eligible guest views.
After opt-in, one view and one booking click per ticket can increment the
UTC date and page bucket with a conditional write. No campaign slug or
referrer goes to external analytics. Count linked enquiry records separately.
Creation of page_metrics is additive. On rollback leave the counters intact.
Verify consent and concurrent writes in tests/measurement.test.cjs and
tests/remote-collection-contract.cjs, the consent callback in tests/google-reports.php,
and reporting periods and access in tests/business-dashboard.php.

The existing published service projection supplies the visible HTML answers,
breadcrumb and Service metadata. The directory links the FAQ only when
services are enabled. Test with scripts disabled in tests/browser/public-reading.cjs.
No rich result, crawler visit or indexing outcome is assumed.

BusinessDashboardService counts confirmed reservations by confirmation time,
contacts and valid inbox tickets by creation time. The window starts at midnight
UTC and includes today. Compare with the prior 7 or 30 days. Outstanding work
spans all dates. Attribute support chat tickets only by recorded context and
generated blog drafts only by the typed admin draft event. Never infer a saved
post, publication or conversion from a chat event.

## Interaction

Following `rea-wp-interactivity-api`, use server-rendered links and native
disclosures. The enhanced chat sizes the panel to the visible viewport.
Only the transcript scrolls during conversation. Old diagnostic fragments
redirect to the equivalent owner page. The no-script page retains workflow links.

Exercise `tests/business-dashboard.php` and `tests/google-reports.php` for role,
range and error cases. Run `owner-routes`, `agent-workspace` and `admin-navigation`
in the browser suite to verify queue counts, focus, long replies and short screens.
Synthetic data cannot establish live provider access or hosted totals.
