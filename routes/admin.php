<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\AiProviderController;
use App\Http\Controllers\Admin\AdminBlogPostController;
use App\Http\Controllers\Admin\BlogAiAssistantController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AreaDashboardController;
use App\Http\Controllers\Admin\AnalyticsDashboardController;
use App\Http\Controllers\Admin\AssetPerformanceReportController;
use App\Http\Controllers\Admin\BlogContentPerformanceReportController;
use App\Http\Controllers\Admin\FinancialReportController;
use App\Http\Controllers\Admin\AdminDownloadController;
use App\Http\Controllers\Admin\AdminLicenseController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AssetController;
use App\Http\Controllers\Admin\AssetAiSuggestionController;
use App\Http\Controllers\Admin\AiKeywordExclusionController;
use App\Http\Controllers\Admin\AiPromptExampleController;
use App\Http\Controllers\Admin\AiImagePromptController;
use App\Http\Controllers\Admin\AiSavedPromptController;
use App\Http\Controllers\Admin\AssetConfigurationTemplateController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CustomerConversionReportController;
use App\Http\Controllers\Admin\CustomerRetentionReportController;
use App\Http\Controllers\Admin\CustomerExperienceOperationsController;
use App\Http\Controllers\Admin\CommentModerationController;
use App\Http\Controllers\Admin\ImageController;
use App\Http\Controllers\Admin\LicenseTypeController;
use App\Http\Controllers\Admin\MarketingCampaignController;
use App\Http\Controllers\Admin\MarketingCampaignPerformanceReportController;
use App\Http\Controllers\Admin\AdvertiserController;
use App\Http\Controllers\Admin\AdvertiserMembershipController;
use App\Http\Controllers\Admin\AdPlacementController;
use App\Http\Controllers\Admin\AdvertisingCampaignController;
use App\Http\Controllers\Admin\AdvertisingInvoiceController;
use App\Http\Controllers\Admin\AdCreativeController;
use App\Http\Controllers\Admin\MarketplaceOperationsReportController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SearchDiscoveryReportController;
use App\Http\Controllers\Admin\SearchTermIntelligenceController;
use App\Http\Controllers\Admin\DownloadLicenseUtilizationReportController;
use App\Http\Controllers\Admin\DiscoveryCollectionPlacementController;
use App\Http\Controllers\Admin\HomepageDiscoveryController;
use App\Http\Controllers\Admin\DiscoveryPerformanceReportController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\TrendingAssetController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImpersonationController;
use App\Http\Controllers\Admin\SponsorshipPackageController;
use App\Http\Controllers\Admin\SponsorshipLeadController;
use App\Http\Controllers\Admin\SponsorshipProposalController;
use App\Http\Controllers\Admin\AdInventoryController;
use App\Http\Controllers\Admin\PageHelpController;
use App\Http\Controllers\Admin\PageHelpTransferController;
use App\Http\Controllers\Admin\PublicPageController;
use App\Http\Controllers\Admin\PublicPageTransferController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\EmailDeliveryLogController;
use App\Http\Controllers\Admin\CommunicationSettingController;


Route::middleware(['auth', 'verified', 'permission:view_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)
            ->name('dashboard');

        Route::get('/assets-dashboard', [AreaDashboardController::class, 'assets'])->name('dashboards.assets');
        Route::get('/blog-dashboard', [AreaDashboardController::class, 'blog'])->name('dashboards.blog');
        Route::get('/advertising-dashboard', [AreaDashboardController::class, 'advertising'])->name('dashboards.advertising');
        Route::get('/marketing-dashboard', [AreaDashboardController::class, 'marketing'])->name('dashboards.marketing');
        Route::get('/administration-dashboard', [AreaDashboardController::class, 'administration'])->name('dashboards.administration');


        Route::get('/discovery/trending', [TrendingAssetController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('discovery.trending.index');
        Route::patch('/discovery/trending/{asset}', [TrendingAssetController::class, 'update'])
            ->middleware('permission:manage_images')
            ->name('discovery.trending.update');
        Route::post('/discovery/trending/rebuild', [TrendingAssetController::class, 'rebuild'])
            ->middleware('permission:manage_images')
            ->name('discovery.trending.rebuild');

        Route::get('/discovery/collections', [DiscoveryCollectionPlacementController::class, 'index'])
            ->middleware('permission:manage_collections')
            ->name('discovery.collections.index');
        Route::post('/discovery/collections', [DiscoveryCollectionPlacementController::class, 'store'])
            ->middleware('permission:manage_collections')
            ->name('discovery.collections.store');
        Route::put('/discovery/collections/{placement}', [DiscoveryCollectionPlacementController::class, 'update'])
            ->middleware('permission:manage_collections')
            ->name('discovery.collections.update');
        Route::delete('/discovery/collections/{placement}', [DiscoveryCollectionPlacementController::class, 'destroy'])
            ->middleware('permission:manage_collections')
            ->name('discovery.collections.destroy');


        Route::get('/discovery/homepage', [HomepageDiscoveryController::class, 'index'])
            ->middleware('permission:manage_site_settings')
            ->name('discovery.homepage.index');
        Route::patch('/discovery/homepage/{section}', [HomepageDiscoveryController::class, 'update'])
            ->middleware('permission:manage_site_settings')
            ->name('discovery.homepage.update');


        Route::get('/discovery/search-intelligence', [SearchTermIntelligenceController::class, 'index'])
            ->middleware('permission:view_reports')->name('discovery.search-intelligence.index');
        Route::post('/discovery/search-intelligence/rebuild', [SearchTermIntelligenceController::class, 'rebuild'])
            ->middleware('permission:view_reports')->name('discovery.search-intelligence.rebuild');
        Route::post('/discovery/search-intelligence/{searchTerm}/analyze', [SearchTermIntelligenceController::class, 'analyze'])
            ->middleware('permission:manage_site_settings')->name('discovery.search-intelligence.analyze');
        Route::patch('/discovery/search-intelligence/{searchTerm}', [SearchTermIntelligenceController::class, 'update'])
            ->middleware('permission:manage_site_settings')->name('discovery.search-intelligence.update');

        Route::get('/analytics/discovery', [DiscoveryPerformanceReportController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('analytics.discovery.index');

        Route::get('/analytics', AnalyticsDashboardController::class)
            ->middleware('permission:view_reports')
            ->name('analytics.index');

        Route::get('/analytics/retention', CustomerRetentionReportController::class)
            ->middleware('permission:view_reports')
            ->name('analytics.retention');

        Route::get('/customer-experience', [CustomerExperienceOperationsController::class, 'index'])
            ->middleware('permission:manage_orders')
            ->name('customer-experience.index');
        Route::post('/customer-experience/maintain', [CustomerExperienceOperationsController::class, 'maintain'])
            ->middleware('permission:manage_orders')
            ->name('customer-experience.maintain');

        Route::get('/analytics/financial', [FinancialReportController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('analytics.financial');

        Route::get('/analytics/financial/export', [FinancialReportController::class, 'export'])
            ->middleware('permission:view_reports')
            ->name('analytics.financial.export');

        Route::get('/analytics/assets', [AssetPerformanceReportController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('analytics.assets.index');

        Route::get('/analytics/assets/export', [AssetPerformanceReportController::class, 'export'])
            ->middleware('permission:view_reports')
            ->name('analytics.assets.export');

        Route::get('/analytics/assets/{asset}', [AssetPerformanceReportController::class, 'show'])
            ->middleware('permission:view_reports')
            ->name('analytics.assets.show');


        Route::get('/analytics/customers', [CustomerConversionReportController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('analytics.customers.index');

        Route::get('/analytics/customers/export', [CustomerConversionReportController::class, 'export'])
            ->middleware('permission:view_reports')
            ->name('analytics.customers.export');

        Route::get('/analytics/customers/{user}', [CustomerConversionReportController::class, 'show'])
            ->middleware('permission:view_reports')
            ->name('analytics.customers.show');


        Route::get('/analytics/blog', [BlogContentPerformanceReportController::class, 'index'])
            ->middleware('permission:view_reports')
            ->name('analytics.blog.index');

        Route::get('/analytics/blog/export', [BlogContentPerformanceReportController::class, 'export'])
            ->middleware('permission:view_reports')
            ->name('analytics.blog.export');

        Route::get('/analytics/blog/{blogPost}', [BlogContentPerformanceReportController::class, 'show'])
            ->middleware('permission:view_reports')
            ->name('analytics.blog.show');

        Route::get('/analytics/campaigns', [MarketingCampaignPerformanceReportController::class, 'index'])
            ->middleware('permission:view_reports')->name('analytics.campaigns.index');
        Route::get('/analytics/campaigns/export', [MarketingCampaignPerformanceReportController::class, 'export'])
            ->middleware('permission:view_reports')->name('analytics.campaigns.export');
        Route::get('/analytics/campaigns/{marketingCampaign}', [MarketingCampaignPerformanceReportController::class, 'show'])
            ->middleware('permission:view_reports')->name('analytics.campaigns.show');

        Route::get('/analytics/search', [SearchDiscoveryReportController::class, 'index'])
            ->middleware('permission:view_reports')->name('analytics.search.index');
        Route::get('/analytics/search/export', [SearchDiscoveryReportController::class, 'export'])
            ->middleware('permission:view_reports')->name('analytics.search.export');
        Route::get('/analytics/search/{term}', [SearchDiscoveryReportController::class, 'show'])
            ->middleware('permission:view_reports')->where('term', '.*')->name('analytics.search.show');

        Route::get('/analytics/downloads', [DownloadLicenseUtilizationReportController::class, 'index'])
            ->middleware('permission:view_reports')->name('analytics.downloads.index');
        Route::get('/analytics/downloads/export', [DownloadLicenseUtilizationReportController::class, 'export'])
            ->middleware('permission:view_reports')->name('analytics.downloads.export');
        Route::get('/analytics/downloads/{license}', [DownloadLicenseUtilizationReportController::class, 'show'])
            ->middleware('permission:view_reports')->name('analytics.downloads.show');

        Route::get('/analytics/operations', [MarketplaceOperationsReportController::class, 'index'])
            ->middleware('permission:view_reports')->name('analytics.operations.index');
        Route::get('/analytics/operations/export', [MarketplaceOperationsReportController::class, 'export'])
            ->middleware('permission:view_reports')->name('analytics.operations.export');
        Route::get('/analytics/operations/{order}', [MarketplaceOperationsReportController::class, 'show'])
            ->middleware('permission:view_reports')->name('analytics.operations.show');



        Route::get('/communications/email-templates', [EmailTemplateController::class, 'index'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.index');
        Route::get('/communications/email-templates/{emailTemplate}/edit', [EmailTemplateController::class, 'edit'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.edit');
        Route::put('/communications/email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.update');
        Route::post('/communications/email-templates/{emailTemplate}/restore', [EmailTemplateController::class, 'restore'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.restore');
        Route::post('/communications/email-templates/{emailTemplate}/preview', [EmailTemplateController::class, 'preview'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.preview');
        Route::post('/communications/email-templates/{emailTemplate}/test', [EmailTemplateController::class, 'sendTest'])
            ->middleware('permission:manage_communications')
            ->name('communications.email-templates.test');

        Route::get('/communications/delivery-activity', [EmailDeliveryLogController::class, 'index'])
            ->middleware('permission:manage_communications')
            ->name('communications.delivery-activity.index');
        Route::post('/communications/delivery-activity/{emailDeliveryLog}/retry', [EmailDeliveryLogController::class, 'retry'])
            ->middleware('permission:manage_communications')
            ->name('communications.delivery-activity.retry');
        Route::get('/communications/settings', [CommunicationSettingController::class, 'edit'])
            ->middleware('permission:manage_communications')
            ->name('communications.settings.edit');
        Route::put('/communications/settings', [CommunicationSettingController::class, 'update'])
            ->middleware(['permission:manage_communications', 'block.impersonation'])
            ->name('communications.settings.update');
        Route::post('/communications/settings/test-smtp', [CommunicationSettingController::class, 'testSmtp'])
            ->middleware(['permission:manage_communications', 'block.impersonation', 'throttle:3,1'])
            ->name('communications.settings.test-smtp');

        Route::get('/feature-management', [\App\Http\Controllers\Admin\MarketplaceFeatureController::class, 'index'])
            ->middleware('permission:manage_site_settings')->name('feature-management.index');
        Route::post('/feature-management/preset', [\App\Http\Controllers\Admin\MarketplaceFeatureController::class, 'applyPreset'])
            ->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('feature-management.preset');
        Route::post('/feature-management/custom-presets', [\App\Http\Controllers\Admin\MarketplaceCustomPresetController::class, 'store'])
            ->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('feature-management.custom.store');
        Route::put('/feature-management/custom-presets/{id}', [\App\Http\Controllers\Admin\MarketplaceCustomPresetController::class, 'update'])
            ->whereNumber('id')->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('feature-management.custom.update');
        Route::delete('/feature-management/custom-presets/{id}', [\App\Http\Controllers\Admin\MarketplaceCustomPresetController::class, 'destroy'])
            ->whereNumber('id')->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('feature-management.custom.destroy');
        Route::patch('/feature-management/{feature}', [\App\Http\Controllers\Admin\MarketplaceFeatureController::class, 'update'])
            ->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('feature-management.update');

        Route::get('/navigation', [\App\Http\Controllers\Admin\CmsNavigationController::class, 'index'])->middleware('permission:manage_site_settings')->name('navigation.index');
        Route::post('/navigation/pages/{publicPage:id}/publication', [\App\Http\Controllers\Admin\CmsNavigationController::class, 'pagePublication'])->middleware(['permission:manage_site_settings','permission:manage_public_pages','block.impersonation'])->name('navigation.pages.publication');
        Route::put('/navigation', [\App\Http\Controllers\Admin\CmsNavigationController::class, 'update'])->middleware(['permission:manage_site_settings','block.impersonation'])->name('navigation.update');

        Route::get('/site-settings', [SiteSettingController::class, 'index'])
            ->middleware('permission:manage_site_settings')
            ->name('site-settings.index');

        Route::post('/site-settings/footer', [SiteSettingController::class, 'activateFooter'])
            ->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('site-settings.footer.activate');
        Route::post('/site-settings/homepage', [SiteSettingController::class, 'activateHomepage'])
            ->middleware(['permission:manage_site_settings', 'block.impersonation'])->name('site-settings.homepage.activate');

        Route::match(['post', 'put'], '/site-settings', [SiteSettingController::class, 'update'])
            ->middleware('permission:manage_site_settings')
            ->name('site-settings.update');



        Route::resource('sponsorship-packages', SponsorshipPackageController::class)->except(['show'])->middleware('permission:manage_sponsorship_packages');
        Route::resource('sponsorship-leads', SponsorshipLeadController::class)->except(['destroy'])->middleware('permission:manage_sponsorship_leads');
        Route::post('/sponsorship-leads/{sponsorshipLead}/activities', [SponsorshipLeadController::class, 'activity'])->middleware('permission:manage_sponsorship_leads')->name('sponsorship-leads.activities.store');
        Route::resource('sponsorship-proposals', SponsorshipProposalController::class)->except(['destroy'])->middleware('permission:manage_sponsorship_proposals');
        Route::post('/sponsorship-proposals/{sponsorshipProposal}/status', [SponsorshipProposalController::class, 'status'])->middleware('permission:manage_sponsorship_proposals')->name('sponsorship-proposals.status');
        Route::post('/sponsorship-proposals/{sponsorshipProposal}/convert', [SponsorshipProposalController::class, 'convert'])->middleware('permission:convert_sponsorship_proposals')->name('sponsorship-proposals.convert');
        Route::get('/ad-inventory', [AdInventoryController::class, 'index'])->middleware('permission:manage_ad_inventory')->name('ad-inventory.index');

        Route::resource('advertisers', AdvertiserController::class)->middleware('permission:manage_advertisers');
        Route::post('/advertisers/{advertiser}/memberships', [AdvertiserMembershipController::class, 'store'])->middleware('permission:manage_advertisers')->name('advertisers.memberships.store');
        Route::patch('/advertisers/{advertiser}/memberships/{membership}', [AdvertiserMembershipController::class, 'update'])->middleware('permission:manage_advertisers')->name('advertisers.memberships.update');
        Route::delete('/advertisers/{advertiser}/memberships/{membership}', [AdvertiserMembershipController::class, 'destroy'])->middleware('permission:manage_advertisers')->name('advertisers.memberships.destroy');
        Route::resource('ad-placements', AdPlacementController::class)->except(['show'])->middleware('permission:manage_ad_placements');
        Route::resource('ad-campaigns', AdvertisingCampaignController::class)->middleware('permission:manage_ad_campaigns');
        Route::get('/advertising-invoices', [AdvertisingInvoiceController::class, 'index'])->middleware('permission:view_advertising_billing')->name('advertising-invoices.index');
        Route::get('/advertising-invoices/create', [AdvertisingInvoiceController::class, 'create'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.create');
        Route::post('/advertising-invoices', [AdvertisingInvoiceController::class, 'store'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.store');
        Route::get('/advertising-invoices/{advertisingInvoice}', [AdvertisingInvoiceController::class, 'show'])->middleware('permission:view_advertising_billing')->name('advertising-invoices.show');
        Route::get('/advertising-invoices/{advertisingInvoice}/edit', [AdvertisingInvoiceController::class, 'edit'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.edit');
        Route::put('/advertising-invoices/{advertisingInvoice}', [AdvertisingInvoiceController::class, 'update'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.update');
        Route::post('/advertising-invoices/{advertisingInvoice}/issue', [AdvertisingInvoiceController::class, 'issue'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.issue');
        Route::post('/advertising-invoices/{advertisingInvoice}/void', [AdvertisingInvoiceController::class, 'void'])->middleware('permission:manage_advertising_invoices')->name('advertising-invoices.void');
        Route::post('/advertising-invoices/{advertisingInvoice}/payments', [AdvertisingInvoiceController::class, 'payment'])->middleware('permission:record_advertising_payments')->name('advertising-invoices.payments.store');
        Route::post('/advertising-invoices/{advertisingInvoice}/refunds', [AdvertisingInvoiceController::class, 'refund'])->middleware('permission:refund_advertising_payments')->name('advertising-invoices.refunds.store');
        Route::post('/advertising-invoices/{advertisingInvoice}/checkout', [AdvertisingInvoiceController::class, 'checkout'])->middleware('permission:record_advertising_payments')->name('advertising-invoices.checkout');
        Route::post('/ad-campaigns/{adCampaign}/submit', [AdvertisingCampaignController::class, 'submit'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.submit');
        Route::post('/ad-campaigns/{adCampaign}/decision', [AdvertisingCampaignController::class, 'approve'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.decision');
        Route::post('/ad-campaigns/{adCampaign}/launch', [AdvertisingCampaignController::class, 'launch'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.launch');
        Route::post('/ad-campaigns/{adCampaign}/pause', [AdvertisingCampaignController::class, 'pause'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.pause');
        Route::post('/ad-campaigns/{adCampaign}/resume', [AdvertisingCampaignController::class, 'resume'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.resume');
        Route::post('/ad-campaigns/{adCampaign}/complete', [AdvertisingCampaignController::class, 'complete'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.complete');
        Route::get('/ad-campaigns/{adCampaign}/creatives', [AdCreativeController::class, 'index'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.index');
        Route::get('/ad-campaigns/{adCampaign}/creatives/create', [AdCreativeController::class, 'create'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.create');
        Route::post('/ad-campaigns/{adCampaign}/creatives', [AdCreativeController::class, 'store'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.store');
        Route::get('/ad-campaigns/{adCampaign}/creatives/{creative}/edit', [AdCreativeController::class, 'edit'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.edit');
        Route::put('/ad-campaigns/{adCampaign}/creatives/{creative}', [AdCreativeController::class, 'update'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.update');
        Route::delete('/ad-campaigns/{adCampaign}/creatives/{creative}', [AdCreativeController::class, 'destroy'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.destroy');
        Route::post('/ad-campaigns/{adCampaign}/creatives/{creative}/submit', [AdCreativeController::class, 'submit'])->middleware('permission:manage_ad_campaigns')->name('ad-campaigns.creatives.submit');
        Route::post('/ad-campaigns/{adCampaign}/creatives/{creative}/decision', [AdCreativeController::class, 'decision'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.creatives.decision');
        Route::post('/ad-campaigns/{adCampaign}/creatives/{creative}/return-to-draft', [AdCreativeController::class, 'returnToDraft'])->middleware('permission:approve_ad_campaigns')->name('ad-campaigns.creatives.return-to-draft');

        Route::resource('marketing-campaigns', MarketingCampaignController::class)
            ->except(['show'])
            ->middleware('permission:manage_site_settings');

        Route::resource('permissions', PermissionController::class)
            ->except(['show'])
            ->middleware('permission:manage_permissions');

        Route::resource('roles', RoleController::class)
            ->except(['show'])
            ->middleware('permission:manage_roles');

        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:manage_users')
            ->name('users.index');

        Route::get('/users/impersonation', [UserImpersonationController::class, 'index'])
            ->middleware('permission:impersonate_users')
            ->name('users.impersonation.index');

        Route::get('/users/{user}', [UserController::class, 'show'])
            ->middleware('permission:manage_users')
            ->name('users.show');

        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->middleware('permission:manage_users')
            ->name('users.edit');

        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:manage_users')
            ->name('users.update');

        Route::post('/users/{user}/impersonate', [UserImpersonationController::class, 'store'])
            ->middleware('permission:impersonate_users')
            ->name('users.impersonate');

        Route::resource('categories', CategoryController::class)
            ->middleware('permission:manage_categories');

        Route::resource('tags', TagController::class)
            ->middleware('permission:manage_tags');

        Route::resource('collections', CollectionController::class)
            ->middleware('permission:manage_collections');

        Route::resource('images', ImageController::class)
            ->middleware('permission:manage_images');

        Route::post('/ai-content/field-assistance', \App\Http\Controllers\Admin\FieldAssistanceController::class)
            ->middleware(['permission:manage_ai_content', 'block.impersonation', 'throttle:6,1'])
            ->name('ai-content.field-assistance');

        Route::post('/ai-content/image-field-assistance', \App\Http\Controllers\Admin\ImageFieldAssistanceController::class)
            ->middleware(['permission:manage_ai_content', 'block.impersonation', 'throttle:6,1'])
            ->name('ai-content.image-field-assistance');

        Route::get('/ai-providers/usage/export', [AiProviderController::class, 'exportUsage'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.usage.export');
        Route::get('/ai-providers', [AiProviderController::class, 'index'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.index');
        Route::post('/ai-providers', [AiProviderController::class, 'store'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.store');
        Route::put('/ai-providers/administration', [AiProviderController::class, 'saveAdministration'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.administration');
        Route::put('/ai-providers/assignments', [AiProviderController::class, 'saveAssignments'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.assignments');
        Route::put('/ai-providers/{aiProvider}', [AiProviderController::class, 'update'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.update');
        Route::delete('/ai-providers/{aiProvider}', [AiProviderController::class, 'destroy'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.destroy');
        Route::post('/ai-providers/{aiProvider}/test', [AiProviderController::class, 'test'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.test');
        Route::get('/ai-providers/{aiProvider}/models', [AiProviderController::class, 'models'])->middleware(['permission:manage_ai_content', 'block.impersonation'])->name('ai-providers.models');

        Route::get('/ai-content/image-prompts', [AiSavedPromptController::class, 'index'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.index');
        Route::get('/ai-content/image-prompts/create', [AiSavedPromptController::class, 'create'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.create');
        Route::post('/ai-content/image-prompts/generate', [AiSavedPromptController::class, 'generate'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.generate');
        Route::post('/ai-content/image-prompts', [AiSavedPromptController::class, 'store'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.store');
        Route::get('/ai-content/image-prompts/{aiSavedPrompt}/edit', [AiSavedPromptController::class, 'edit'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.edit');
        Route::put('/ai-content/image-prompts/{aiSavedPrompt}', [AiSavedPromptController::class, 'update'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.update');
        Route::delete('/ai-content/image-prompts/{aiSavedPrompt}', [AiSavedPromptController::class, 'destroy'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.destroy');
        Route::post('/ai-content/image-prompts/{aiSavedPrompt}/refine', [AiSavedPromptController::class, 'refine'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.refine');
        Route::post('/ai-content/image-prompts/{aiSavedPrompt}/versions/{version}/restore', [AiSavedPromptController::class, 'restore'])->middleware('permission:manage_ai_content')->name('ai-content.image-prompts.versions.restore');
        Route::get('/ai-content/history', [AiImagePromptController::class, 'history'])->middleware('permission:manage_ai_content')->name('ai-content.history');
        Route::get('/ai-content/prompt-library', [AiPromptExampleController::class, 'index'])->middleware('permission:manage_ai_content')->name('ai-content.prompt-library.index');
        Route::post('/ai-content/prompt-library', [AiPromptExampleController::class, 'store'])->middleware('permission:manage_ai_content')->name('ai-content.prompt-library.store');
        Route::put('/ai-content/prompt-library/{aiPromptExample}', [AiPromptExampleController::class, 'update'])->middleware('permission:manage_ai_content')->name('ai-content.prompt-library.update');
        Route::delete('/ai-content/prompt-library/{aiPromptExample}', [AiPromptExampleController::class, 'destroy'])->middleware('permission:manage_ai_content')->name('ai-content.prompt-library.destroy');
        Route::post('/ai-content/prompt-library/import', [AiPromptExampleController::class, 'import'])->middleware('permission:manage_ai_content')->name('ai-content.prompt-library.import');

        Route::get('/ai-keyword-exclusions', [AiKeywordExclusionController::class, 'index'])
            ->middleware('permission:manage_images')
            ->name('ai-keyword-exclusions.index');
        Route::post('/ai-keyword-exclusions', [AiKeywordExclusionController::class, 'store'])
            ->middleware('permission:manage_images')
            ->name('ai-keyword-exclusions.store');
        Route::post('/ai-keyword-exclusions/bulk', [AiKeywordExclusionController::class, 'bulkStore'])
            ->middleware('permission:manage_images')
            ->name('ai-keyword-exclusions.bulk-store');
        Route::patch('/ai-keyword-exclusions/{aiKeywordExclusion}', [AiKeywordExclusionController::class, 'update'])
            ->middleware('permission:manage_images')
            ->name('ai-keyword-exclusions.update');
        Route::delete('/ai-keyword-exclusions/{aiKeywordExclusion}', [AiKeywordExclusionController::class, 'destroy'])
            ->middleware('permission:manage_images')
            ->name('ai-keyword-exclusions.destroy');

        Route::post('/assets/{asset}/ai-suggestions', [AssetAiSuggestionController::class, 'store'])
            ->middleware('permission:manage_images')
            ->name('assets.ai-suggestions.store');

        Route::post('/assets/{asset}/ai-suggestions/{suggestion}/apply', [AssetAiSuggestionController::class, 'apply'])
            ->middleware('permission:manage_images')
            ->name('assets.ai-suggestions.apply');

        Route::get('/assets/{asset}/files/{assetFile}/preview', [AssetController::class, 'previewFile'])
            ->middleware('permission:manage_images')
            ->name('assets.files.preview');

        Route::post('/assets/{asset}/files', [AssetController::class, 'addFiles'])
            ->middleware('permission:manage_images')
            ->name('assets.files.store');

        Route::put('/assets/{asset}/files/order', [AssetController::class, 'reorderFiles'])
            ->middleware('permission:manage_images')
            ->name('assets.files.order');

        Route::patch('/assets/{asset}/files/{assetFile}', [AssetController::class, 'updateFile'])
            ->middleware('permission:manage_images')
            ->name('assets.files.update');

        Route::post('/assets/{asset}/files/{assetFile}/replace', [AssetController::class, 'replaceFile'])
            ->middleware('permission:manage_images')
            ->name('assets.files.replace');

        Route::delete('/assets/{asset}/files/{assetFile}', [AssetController::class, 'destroyFile'])
            ->middleware('permission:manage_images')
            ->name('assets.files.destroy');

        Route::put('/assets/{asset}/configurations', [AssetController::class, 'updateConfigurations'])
            ->middleware('permission:manage_images')
            ->name('assets.configurations.update');

        Route::post('/assets/{asset}/presentation', [AssetController::class, 'updatePresentation'])
            ->middleware(['permission:manage_images'])
            ->name('assets.presentation.update');

        Route::put('/assets/{asset}/relationships', [AssetController::class, 'updateRelationships'])
            ->middleware('permission:manage_images')
            ->name('assets.relationships.update');

        Route::put('/assets/{asset}/offerings', [AssetController::class, 'updateOfferings'])
            ->middleware('permission:manage_images')
            ->name('assets.offerings.update');

        Route::get('/assets/product-wizard', [AssetController::class, 'productWizard'])->middleware('permission:manage_images')->name('assets.product-wizard');
        Route::post('/assets/product-wizard', [AssetController::class, 'storeProduct'])->middleware('permission:manage_images')->name('assets.product-wizard.store');

        Route::get('/assets/pickup', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'pickup'])->middleware('permission:manage_images')->name('pickup.index');
        Route::post('/assets/pickup', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'savePickup'])->middleware('permission:manage_images')->name('pickup.store');
        Route::put('/assets/pickup/{id}', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'savePickup'])->whereNumber('id')->middleware('permission:manage_images')->name('pickup.update');
        Route::patch('/assets/{asset}/pickup', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'assignPickup'])->middleware('permission:manage_images')->name('pickup.assign');
        Route::get('/assets/shipping', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'index'])->middleware('permission:manage_images')->name('shipping.index');
        Route::post('/assets/shipping/zones', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'zone'])->middleware('permission:manage_images')->name('shipping.zones.store');
        Route::put('/assets/shipping/zones/{id}', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'zone'])->whereNumber('id')->middleware('permission:manage_images')->name('shipping.zones.update');
        Route::delete('/assets/shipping/zones/{id}', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'deleteZone'])->whereNumber('id')->middleware('permission:manage_images')->name('shipping.zones.destroy');
        Route::post('/assets/shipping/profiles', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'profile'])->middleware('permission:manage_images')->name('shipping.profiles.store');
        Route::put('/assets/shipping/profiles/{id}', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'profile'])->whereNumber('id')->middleware('permission:manage_images')->name('shipping.profiles.update');
        Route::post('/assets/shipping/rates', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'rate'])->middleware('permission:manage_images')->name('shipping.rates.store');
        Route::put('/assets/shipping/rates/{id}', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'rate'])->whereNumber('id')->middleware('permission:manage_images')->name('shipping.rates.update');
        Route::patch('/assets/{asset}/shipping-profile', [\App\Http\Controllers\Admin\ShippingManagementController::class, 'assign'])->middleware('permission:manage_images')->name('shipping.assign');

        Route::get('/assets/inventory', [\App\Http\Controllers\Admin\InventoryDashboardController::class, 'index'])->middleware('permission:manage_images')->name('inventory.index');
        Route::get('/assets/inventory/export', [\App\Http\Controllers\Admin\InventoryDashboardController::class, 'export'])->middleware('permission:manage_images')->name('inventory.export');
        Route::patch('/assets/{asset}/inventory/variants/{variant}/threshold', [\App\Http\Controllers\Admin\InventoryDashboardController::class, 'threshold'])->whereNumber('variant')->middleware('permission:manage_images')->name('inventory.threshold');
        Route::post('/assets/{asset}/inventory/variants', [\App\Http\Controllers\Admin\ProductInventoryController::class, 'store'])->middleware('permission:manage_images')->name('assets.inventory.store');
        Route::post('/assets/{asset}/inventory/variants/generate', [\App\Http\Controllers\Admin\ProductInventoryController::class, 'generate'])->middleware('permission:manage_images')->name('assets.inventory.generate');
        Route::patch('/assets/{asset}/inventory/variants/{variant}', [\App\Http\Controllers\Admin\ProductInventoryController::class, 'update'])->whereNumber('variant')->middleware('permission:manage_images')->name('assets.inventory.update');
        Route::post('/assets/{asset}/inventory/variants/{variant}/adjust', [\App\Http\Controllers\Admin\ProductInventoryController::class, 'adjust'])->whereNumber('variant')->middleware('permission:manage_images')->name('assets.inventory.adjust');
        Route::post('/assets/{asset}/inventory/variants/{variant}/repair', [\App\Http\Controllers\Admin\ProductInventoryController::class, 'repair'])->whereNumber('variant')->middleware('permission:manage_images')->name('assets.inventory.repair');
        Route::get('/assets/{asset}/product-edit', [AssetController::class, 'editProduct'])->middleware('permission:manage_images')->name('assets.product-edit');
        Route::post('/assets/{asset}/publish-product', [AssetController::class, 'publishProduct'])->middleware('permission:manage_images')->name('assets.publish-product');
        Route::patch('/assets/{asset}/product-price', [AssetController::class, 'updateProductPrice'])->middleware('permission:manage_images')->name('assets.product-price');
        Route::post('/assets/{asset}/duplicate-product', [AssetController::class, 'duplicateProduct'])->middleware('permission:manage_images')->name('assets.duplicate-product');

        Route::resource('assets', AssetController::class)
            ->except(['show'])
            ->middleware('permission:manage_images');

        Route::resource('configuration-templates', AssetConfigurationTemplateController::class)
            ->except(['show'])
            ->middleware('permission:manage_images');

        Route::resource('license-types', LicenseTypeController::class)
            ->except(['show'])
            ->middleware('permission:manage_license_types');

        Route::get('/orders', [AdminOrderController::class, 'index'])
            ->middleware('permission:manage_orders')
            ->name('orders.index');

        Route::get('/orders/reservations', [AdminOrderController::class, 'reservations'])->middleware('permission:manage_orders')->name('orders.reservations');
        Route::post('/orders/{order}/reconcile', [AdminOrderController::class, 'reconcile'])->middleware('permission:manage_orders')->name('orders.reconcile');

        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])
            ->middleware('permission:manage_orders')
            ->name('orders.show');


        Route::patch('/orders/{order}/fulfillment', [AdminOrderController::class, 'updateFulfillment'])
            ->middleware('permission:manage_orders')
            ->name('orders.fulfillment.update');

        Route::get('/orders/{order}/invoice', [AdminOrderController::class, 'invoice'])
            ->middleware('permission:manage_orders')
            ->name('orders.invoice');

        Route::get('/licenses', [AdminLicenseController::class, 'index'])
            ->middleware('permission:manage_licenses')
            ->name('licenses.index');

        Route::get('/licenses/{license}', [AdminLicenseController::class, 'show'])
            ->middleware('permission:manage_licenses')
            ->name('licenses.show');

        Route::patch('/licenses/{license}/lifecycle', [AdminLicenseController::class, 'updateLifecycle'])
            ->middleware('permission:manage_licenses')
            ->name('licenses.lifecycle.update');

        Route::get('/downloads', [AdminDownloadController::class, 'index'])
            ->middleware('permission:manage_downloads')
            ->name('downloads.index');

        Route::get('/downloads/{download}', [AdminDownloadController::class, 'show'])
            ->middleware('permission:manage_downloads')
            ->name('downloads.show');

        Route::prefix('cms-documents')->name('cms-documents.')->middleware(['permission:manage_public_pages','block.impersonation'])->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CmsDocumentController::class,'index'])->name('index');
            Route::get('/catalog', [\App\Http\Controllers\Admin\CmsDocumentController::class,'catalog'])->middleware('throttle:120,1')->name('catalog');
            Route::post('/', [\App\Http\Controllers\Admin\CmsDocumentController::class,'store'])->name('store');
            Route::post('/{document}', [\App\Http\Controllers\Admin\CmsDocumentController::class,'update'])->whereNumber('document')->name('update');
        });

        Route::prefix('cms-forms/submissions')->name('cms-form-submissions.')->middleware(['permission:view_cms_form_submissions','block.impersonation'])->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'export'])->middleware('permission:export_cms_form_submissions')->name('export');
            Route::get('/excel', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'excel'])->middleware('permission:export_cms_form_submissions')->name('excel');
            Route::post('/{submission}/delivery/{attempt}/retry', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'retryDelivery'])->whereNumber(['submission','attempt'])->middleware(['permission:manage_cms_form_submissions','throttle:10,1'])->name('retry-delivery');
            Route::post('/{submission}/ticket', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'ticket'])->whereNumber('submission')->middleware('permission:manage_cms_form_submissions')->name('ticket');
            Route::get('/{submission}/attachments/{attachment}', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'attachment'])->whereNumber(['submission','attachment'])->name('attachment');
            Route::get('/{submission}', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'show'])->whereNumber('submission')->name('show');
            Route::patch('/{submission}', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'update'])->whereNumber('submission')->middleware('permission:manage_cms_form_submissions')->name('update');
            Route::post('/{submission}/notes', [\App\Http\Controllers\Admin\CmsFormSubmissionController::class,'note'])->whereNumber('submission')->middleware('permission:manage_cms_form_submissions')->name('note');
        });

        Route::prefix('cms-forms')->name('cms-forms.')->middleware(['permission:manage_cms_forms','block.impersonation'])->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CmsFormController::class,'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Admin\CmsFormController::class,'store'])->name('store');
            Route::get('/{form}', [\App\Http\Controllers\Admin\CmsFormController::class,'edit'])->whereNumber('form')->name('edit');
            Route::put('/{form}', [\App\Http\Controllers\Admin\CmsFormController::class,'update'])->whereNumber('form')->name('update');
            Route::post('/{form}/publication', [\App\Http\Controllers\Admin\CmsFormController::class,'publication'])->whereNumber('form')->name('publication');
            Route::post('/{form}/duplicate', [\App\Http\Controllers\Admin\CmsFormController::class,'duplicate'])->whereNumber('form')->name('duplicate');
        });

        Route::prefix('cms-style-presets')->name('cms-style-presets.')->middleware('permission:manage_public_pages')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'index'])->name('index');
            Route::get('/{preset}/export', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'export'])->whereNumber('preset')->name('export');
            Route::post('/import', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'import'])->name('import');
            Route::post('/', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'store'])->name('store');
            Route::put('/{preset}', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'update'])->whereNumber('preset')->name('update');
            Route::post('/{preset}/share', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'share'])->whereNumber('preset')->name('share');
            Route::delete('/{preset}', [\App\Http\Controllers\Admin\CmsStylePresetController::class, 'destroy'])->whereNumber('preset')->name('destroy');
        });

        Route::prefix('cms-templates')->name('cms-templates.')->middleware('permission:manage_public_pages')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'index'])->name('index');
            Route::get('/manage', fn (\Illuminate\Http\Request $request) => \Inertia\Inertia::render('Admin/PublicPages/TemplateLibrary',['canManageShared'=>$request->user()->hasPermission('publish_public_pages')]))->name('manage');
            Route::post('/categories', [\App\Http\Controllers\Admin\CmsTemplateController::class,'category'])->name('categories.store');
            Route::put('/categories/{category}', [\App\Http\Controllers\Admin\CmsTemplateController::class,'category'])->whereNumber('category')->name('categories.update');
            Route::delete('/categories/{category}', [\App\Http\Controllers\Admin\CmsTemplateController::class,'deleteCategory'])->whereNumber('category')->name('categories.destroy');
            Route::patch('/{template}/metadata', [\App\Http\Controllers\Admin\CmsTemplateController::class,'metadata'])->whereNumber('template')->name('metadata');
            Route::post('/favorite', [\App\Http\Controllers\Admin\CmsTemplateController::class,'favorite'])->name('favorite');
            Route::post('/application', [\App\Http\Controllers\Admin\CmsTemplateController::class,'recordApplication'])->middleware('throttle:120,1')->name('application');

            Route::get('/{template}/export', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'export'])->whereNumber('template')->name('export');
            Route::post('/import', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'import'])->name('import');
            Route::post('/', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'store'])->name('store');
            Route::put('/{template}', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'update'])->whereNumber('template')->name('update');
            Route::post('/{template}/share', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'share'])->whereNumber('template')->name('share');
            Route::delete('/{template}', [\App\Http\Controllers\Admin\CmsTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
        });

        Route::get('/cms-media', [\App\Http\Controllers\Admin\CmsMediaController::class, 'index'])->middleware('permission:manage_public_pages')->name('cms-media.index');
        Route::post('/cms-media', [\App\Http\Controllers\Admin\CmsMediaController::class, 'store'])->middleware(['permission:manage_public_pages', 'throttle:30,1'])->name('cms-media.store');
        Route::get('/cms-media/assets', [\App\Http\Controllers\Admin\CmsMediaController::class, 'assets'])->middleware('permission:manage_public_pages')->name('cms-media.assets');

        Route::get('/public-pages/export', [PublicPageTransferController::class, 'export'])->name('public-pages.export');
        Route::post('/public-pages/import', [PublicPageTransferController::class, 'import'])->name('public-pages.import');

        Route::post('/public-pages/import-homepage', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'importHomepage'])->middleware('permission:manage_public_pages')->name('public-pages.import-homepage');
        Route::get('/public-pages/{publicPage}/builder/preview', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'preview'])->middleware('permission:manage_public_pages')->name('public-pages.builder.preview');
        Route::get('/public-pages/{publicPage}/builder', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'edit'])->middleware('permission:manage_public_pages')->name('public-pages.builder.edit');
        Route::put('/public-pages/{publicPage}/builder', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'update'])->middleware('permission:manage_public_pages')->name('public-pages.builder.update');

        Route::post('/public-pages/{publicPage}/builder/publish', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'publish'])->middleware('permission:manage_public_pages')->name('public-pages.builder.publish');
        Route::post('/public-pages/{publicPage}/builder/unpublish', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'unpublish'])->middleware('permission:manage_public_pages')->name('public-pages.builder.unpublish');
        Route::post('/public-pages/{publicPage}/builder/restore', [\App\Http\Controllers\Admin\CmsBuilderController::class, 'restore'])->middleware('permission:manage_public_pages')->name('public-pages.builder.restore');

        Route::resource('public-pages', PublicPageController::class)
            ->parameters(['public-pages' => 'publicPage'])
            ->except(['show'])
            ->middleware('permission:manage_public_pages');

        Route::post('/blog-posts/ai-assist', [BlogAiAssistantController::class, 'analyze'])
            ->middleware('permission:manage_blog_posts')
            ->name('blog-posts.ai-assist');

        Route::post('/blog-posts/ai-image-prompt', [BlogAiAssistantController::class, 'generateImagePrompt'])
            ->middleware('permission:manage_blog_posts')
            ->name('blog-posts.ai-image-prompt');

        Route::post('/blog-posts/ai-tags/resolve', [BlogAiAssistantController::class, 'resolveTags'])
            ->middleware('permission:manage_blog_posts')
            ->name('blog-posts.ai-tags.resolve');

        Route::get('/blog-posts/image-library', [AdminBlogPostController::class, 'imageLibrary'])
            ->middleware('permission:manage_blog_posts')
            ->name('blog-posts.image-library');

        Route::resource('blog-posts', AdminBlogPostController::class)
            ->middleware('permission:manage_blog_posts');

        Route::post('/blog-posts/upload-content-image', [AdminBlogPostController::class, 'uploadContentImage'])
            ->middleware('permission:manage_blog_posts')
            ->name('blog-posts.upload-content-image');
    });

Route::middleware(['auth', 'verified', 'permission:manage_comments'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/comments', [CommentModerationController::class, 'index'])
            ->name('comments.index');

        Route::get('/comments/reports', [CommentModerationController::class, 'reports'])
            ->name('comments.reports');

        Route::patch('/comments/{comment}/approve', [CommentModerationController::class, 'approve'])
            ->name('comments.approve');

        Route::patch('/comments/{comment}/hide', [CommentModerationController::class, 'hide'])
            ->name('comments.hide');

        Route::patch('/comments/{comment}/restore', [CommentModerationController::class, 'restore'])
            ->name('comments.restore');

        Route::patch('/comments/{comment}/pin', [CommentModerationController::class, 'pin'])
            ->name('comments.pin');

        Route::patch('/comments/{comment}/unpin', [CommentModerationController::class, 'unpin'])
            ->name('comments.unpin');

        Route::patch('/comments/{comment}/spam', [CommentModerationController::class, 'spam'])
            ->name('comments.spam');

        Route::delete('/comments/{comment}', [CommentModerationController::class, 'destroy'])
            ->name('comments.destroy');

        Route::patch('/comment-reports/{commentReport}/dismiss', [CommentModerationController::class, 'dismissReport'])
            ->name('comment-reports.dismiss');

        Route::patch('/comment-reports/{commentReport}/reviewed', [CommentModerationController::class, 'markReportReviewed'])
            ->name('comment-reports.reviewed');

    });

Route::middleware(['auth', 'verified', 'permission:view_admin', 'permission:view_page_help_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/page-help/coverage', [PageHelpController::class, 'coverage'])
            ->name('page-help.coverage');

        Route::get('/page-help/export', [PageHelpTransferController::class, 'export'])
            ->name('page-help.export');

        Route::post('/page-help/import', [PageHelpTransferController::class, 'import'])
            ->name('page-help.import');

        Route::resource('page-help', PageHelpController::class)
            ->except(['show']);
    });