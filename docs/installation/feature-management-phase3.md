# Feature Management Phase 3

Three independent settings are added: `advertising`, `marketing`, `marketplace_intelligence`. All default to enabled, using the existing feature tables. No migration or seeding is needed.

- Advertising: blocks public delivery and tracking routes, advertiser portal, sponsorship and advertising administration including invoice screens. Records and Stripe callbacks remain intact. Re-enable to settle outstanding invoices or manage existing campaigns. Campaign dates continue to elapse while disabled.
- Marketing: blocks internal campaigns, homepage campaign hero selection and tracking, and the campaign report. Branding and ordinary site settings remain available.
- Marketplace Intelligence: blocks executive reports and search intelligence routes, general AnalyticsTracker event recording and the search intelligence rebuild command. Enabled advertising/marketing still record their own campaign events if analytics configuration permits. Retention, accounting, core dashboard summaries, recommendations and shared operational maintenance are not disabled. Reports may have gaps for periods when general tracking was disabled.

Run `npm run build`, `php artisan optimize:clear`, and `php artisan test --filter=MarketplaceFeatureManagementTest` on the dedicated testing database. Expect 13 tests. Verify each switch independently, including direct URLs, public hero and ad placement behavior, admin navigation, and re-enabling. No change to deployment configuration is included. Public media files already published remain publicly accessible by direct URL; disabling delivery is not revoking file access.
