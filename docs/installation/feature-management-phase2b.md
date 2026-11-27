# Feature Management Phase 2B

Collections and Asset Licensing / Purchases require Store. Disabling licensing blocks current license-backed checkout, cart and offering administration; catalog browsing and historical licenses remain available. This is not yet a license-free physical checkout implementation. Collection filters, suggestions, homepage placements and main detail links are gated. Existing asset assignments and licenses are preserved. Shared asset metadata and some admin reporting/secondary UI remain in scope for later cleanup.

No migration is needed after Phase 1. Build frontend, clear caches, run MarketplaceFeatureManagementTest (10 tests), then verify both switches manually. Website presets remain planned after more modules are integrated.
