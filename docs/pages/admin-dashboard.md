---
type: doc
title: Admin Dashboard
description: Review bookings, enquiries, support, campaign performance and Analytics.
category: page
---
# Admin Dashboard

Open `/admin` as an administrator and choose 7 or 30 days. The current day is
included. Unread enquiries, open tickets and payments to review span all dates.

## Site traffic

The site counts opted-in views on public Home, About, journal and service pages.
Daily totals use UTC. Campaign rows show published pages, clicks to booking
and enquiries linked to each program. A click does not prove a reservation.
Counts begin after consent and cannot reconstruct earlier visits.

## Google Analytics

Save the numeric GA4 property ID and Google web client in Integrations. Enable
the Analytics Data API in that project. In the dashboard select **Connect Google
Analytics** and approve read access with a Google account that has Viewer access
to the property. A web measurement ID alone cannot read reports. A dedicated
service account is also supported and takes precedence when configured.

The dashboard shows web views, active users and sessions in the property’s time
zone. Only opted-in Home and About visits are sent to Google by this installation.
The two reports have different coverage and should never be added together.
For landing pages, open **Full report**. Search Console requires separate access.
