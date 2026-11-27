# Feature management phase 2A

Wish lists and favorites require the store. Saved settings are independent of effective availability. Turning off the store does not write changes to its dependents. The administration screen shows both the saved preference and effective availability. No new migrations or seeders are needed. Existing favorites, shared links and notifications are retained; public share routes and new wish-list notifications are blocked while disabled. Previously queued notifications and historical analytics are not removed.

Run npm run build, php artisan optimize:clear, and php artisan test --filter=MarketplaceFeatureManagementTest. Verify favorites controls, account links, public shared links and re-enable behavior.

Collections, licensing, other modules, notification history and additional cross-module content are outside this increment.
