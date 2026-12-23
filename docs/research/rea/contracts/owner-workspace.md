# Owner workspace

The owner role check in AdminController precedes every HTML and JSON read.
The activity page uses the existing audit reports. It does not add a chat surface
or change model permissions.

## Business reporting

The Site Kit Analytics 4 reference in `sitekit-02` binds a selected property
to a report. The native `rea-wp-performance` adaptation keeps that choice in
Integrations. The initial dashboard uses cached totals or a separate load link.
The optional GET requests only the [GA4 web view metric](https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema)
for the selected dates and web platform. It sends no booking or ticket data.
The session cache expires after 30 minutes. Stale results must match the same
property and dates. Missing credentials, access denial, outages and empty reports
have distinct states. GA4 interprets date labels in the property's time zone.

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
