# Programme booking links

Issue #284 applies the native rea-wpds and rea-wp-interactivity-api guidance.
The shared PHP layout reads the published schedule and service catalogue through
AppointmentService::publicLinks. It passes bookable service IDs to the templates.
The programme introduction, next steps and closing band link to /book. Embedded
sections use the same closing band. Directory cards still open programme details.

A GET creates no hold, enquiry token or payment. The calendar owns availability
and validates each reservation. Programme approval and price remain separate.
No personal data or programme selection is added to the link. The public form
lookup omits unavailable forms, and preview controls remain noninteractive.

Disabled scheduling or an empty bookable catalogue restores the existing enquiry
path. Preserve pending responses and validation errors on the original page.
Missing CMS sources retain their unavailable state. No record migration is needed.

Run the booking case of tests/browser/cashfree-settings.cjs and the CMS forms
and chat tools suites. Check keyboard, touch and no-script links, mobile stacking,
reduced motion and the absence of unused form controls. Run tests/public-webmcp.test.cjs
to check that form questions are returned only when the form is available.
