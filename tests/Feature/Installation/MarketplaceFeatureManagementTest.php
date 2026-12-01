<?php

use App\Models\User;
use App\Services\MarketplaceFeatureService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;

function marketplaceFeatureAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->attach(\App\Models\Role::where('name', 'admin')->firstOrFail()->id);
    return $admin;
}

it('enables the initial modules by default', function (): void {
    expect(app(MarketplaceFeatureService::class)->all())->toBe(['forms' => true, 'store' => true, 'wish_lists' => true, 'collections' => true, 'asset_licensing' => true, 'creative_studio' => true, 'blog' => true, 'advertising' => true, 'marketing' => true, 'marketplace_intelligence' => true, 'ai_integration' => true, 'ai_image_analysis' => true, 'ai_content_studio' => true, 'support_tickets' => true, 'page_help' => true, 'customer_registration' => true, 'customer_notifications' => true, 'ai_search_analysis' => true]);
});

it('restricts feature management to authorized administrators', function (): void {
    $this->get('/admin/feature-management')->assertRedirect();
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->patch('/admin/feature-management/blog', ['enabled' => false])->assertForbidden();
});

it('saves changes, audits them, and blocks disabled public and admin routes', function (): void {
    $admin = marketplaceFeatureAdmin();
    $this->withoutVite();
    $this->actingAs($admin)->get('/admin/feature-management')->assertOk();
    $this->patch('/admin/feature-management/blog', ['enabled' => false])->assertRedirect();
    $this->assertDatabaseHas('marketplace_features', ['feature' => 'blog', 'enabled' => false]);
    $this->assertDatabaseHas('marketplace_feature_changes', ['feature' => 'blog', 'previous_enabled' => true, 'enabled' => false, 'actor_id' => $admin->id]);
    $this->get('/blog')->assertNotFound();
    $this->get('/admin/blog-posts')->assertNotFound();
    $this->get('/sitemaps/articles.xml')->assertNotFound();
    $this->patch('/admin/feature-management/blog', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->enabled('blog'))->toBeTrue();
});

it('blocks store and design operations without blocking purchase history or payment callbacks', function (): void {
    $admin = marketplaceFeatureAdmin();
    $this->actingAs($admin)->patch('/admin/feature-management/store', ['enabled' => false])->assertRedirect();
    $this->patch('/admin/feature-management/creative_studio', ['enabled' => false])->assertRedirect();
    $this->get('/images')->assertNotFound();
    $this->get('/cart')->assertNotFound();
    $this->post('/cart/checkout')->assertNotFound();
    $this->get('/account/designs')->assertNotFound();
    $this->post('/account/designs')->assertNotFound();
    $service = app(MarketplaceFeatureService::class);
    expect($service->allowsPath('/stripe/webhook'))->toBeTrue()
        ->and($service->allowsPath('/account/orders'))->toBeTrue()
        ->and($service->allowsPath('/images/1/download'))->toBeTrue()
        ->and($service->allowsPath('/admin/feature-management'))->toBeTrue();
});

it('rejects unknown feature keys and invalid values', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/not-real', ['enabled' => false])->assertNotFound();
    $this->patch('/admin/feature-management/blog', ['enabled' => 'invalid'])->assertSessionHasErrors('enabled');
    expect(DB::table('marketplace_feature_changes')->count())->toBe(0);
});


it('preserves wish list preferences when the store is disabled', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/store', ['enabled' => false])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->configured()['wish_lists'])->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->enabled('wish_lists'))->toBeFalse();
    $this->get('/account/wish-lists')->assertNotFound();
    $this->patch('/admin/feature-management/store', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->enabled('wish_lists'))->toBeTrue();
    $this->patch('/admin/feature-management/wish_lists', ['enabled' => false])->assertRedirect();
    $this->patch('/admin/feature-management/store', ['enabled' => false])->assertRedirect();
    $this->patch('/admin/feature-management/store', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->configured()['wish_lists'])->toBeFalse()
        ->and(app(MarketplaceFeatureService::class)->enabled('wish_lists'))->toBeFalse();
});

it('blocks wish list operations and notifications independently of the store', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/wish_lists', ['enabled' => false])->assertRedirect();
    foreach (['/favorites', '/account/favorites', '/account/wish-lists', '/shared/wish-lists/token'] as $path) {
        $this->get($path)->assertNotFound();
    }
    $this->post('/assets/1/favorite')->assertNotFound();
    $this->delete('/images/1/favorite')->assertNotFound();
    $this->post('/account/wish-lists')->assertNotFound();
    expect(app(MarketplaceFeatureService::class)->enabled('store'))->toBeTrue()
        ->and(app(\App\Services\Notifications\CustomerDiscoveryNotificationService::class)->scanWishLists())->toBe(['checked' => 0, 'sent' => 0, 'updated' => 0]);
});


it('disables collection routes without disabling the store', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/collections', ['enabled' => false])->assertRedirect();
    foreach (['/collections/example', '/admin/collections', '/admin/discovery/collections'] as $path) {
        $this->get($path)->assertNotFound();
    }
    expect(app(MarketplaceFeatureService::class)->enabled('store'))->toBeTrue();
});

it('disables new licensed purchases while preserving historical access', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/asset_licensing', ['enabled' => false])->assertRedirect();
    $this->get('/cart')->assertNotFound();
    $this->post('/cart/checkout')->assertNotFound();
    $this->post('/checkout/1')->assertNotFound();
    $this->get('/admin/license-types')->assertNotFound();
    $this->put('/admin/assets/1/offerings')->assertNotFound();
    $service = app(MarketplaceFeatureService::class);
    foreach (['images', 'account/licenses/1', 'account/licenses/1/download-all', 'admin/licenses/1', 'checkout/success', 'stripe/webhook'] as $path) {
        expect($service->allowsPath($path))->toBeTrue();
    }
});

it('retains collection and licensing preferences when the store is disabled', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/collections', ['enabled' => false])->assertRedirect();
    $this->patch('/admin/feature-management/store', ['enabled' => false])->assertRedirect();
    $service = app(MarketplaceFeatureService::class);
    expect($service->configured()['asset_licensing'])->toBeTrue()
        ->and($service->enabled('asset_licensing'))->toBeFalse();
    $this->patch('/admin/feature-management/store', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->enabled('asset_licensing'))->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->enabled('collections'))->toBeFalse();
});


it('disables advertising delivery, portal and management independently', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/advertising', ['enabled' => false])->assertRedirect();
    foreach (['/ads/placements/home', '/advertiser', '/admin/advertising-dashboard', '/admin/advertisers', '/admin/ad-campaigns', '/admin/ad-inventory', '/admin/sponsorship-leads', '/admin/advertising-invoices'] as $path) {
        $this->get($path)->assertNotFound();
    }
    $this->post('/ads/creatives/1/impression')->assertNotFound();
    $tools = collect(app(\App\Services\AdminToolRegistry::class)->forUser(auth()->user()))->pluck('tools')->flatten(1)->pluck('href');
    expect($tools->contains('/admin/ad-campaigns'))->toBeFalse()
        ->and($tools->contains('/admin/marketing-campaigns'))->toBeTrue();
    expect(app(\App\Services\PublicAdDeliveryService::class)->select('home'))->toBeNull()
        ->and(app(MarketplaceFeatureService::class)->enabled('marketing'))->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->allowsPath('stripe/webhook'))->toBeTrue();
    $this->patch('/admin/feature-management/advertising', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->allowsPath('advertiser'))->toBeTrue();
});

it('disables marketing without disabling branding or advertising', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/marketing', ['enabled' => false])->assertRedirect();
    $this->get('/admin/marketing-dashboard')->assertNotFound();
    $this->get('/admin/marketing-campaigns')->assertNotFound();
    $this->get('/admin/analytics/campaigns')->assertNotFound();
    $this->post('/marketing-campaigns/1/impression')->assertNotFound();
    expect(app(MarketplaceFeatureService::class)->allowsPath('admin/site-settings'))->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->enabled('advertising'))->toBeTrue();
});

it('disables intelligence reports and general tracking while preserving campaign tracking', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/marketplace_intelligence', ['enabled' => false])->assertRedirect();
    foreach (['/admin/analytics', '/admin/analytics/financial/export', '/admin/discovery/search-intelligence'] as $path) {
        $this->get($path)->assertNotFound();
    }
    config(['analytics.enabled' => true, 'analytics.exclude_bots' => false]);
    $tracker = app(\App\Analytics\AnalyticsTracker::class);
    expect($tracker->record(\App\Enums\AnalyticsEventName::SearchPerformed)->exists)->toBeFalse()
        ->and($tracker->record(\App\Enums\AnalyticsEventName::AdvertisingImpression)->exists)->toBeTrue()
        ->and($tracker->record(\App\Enums\AnalyticsEventName::CampaignViewed)->exists)->toBeTrue();
    $this->artisan('discovery:rebuild-search-intelligence')->expectsOutput('Marketplace Intelligence is disabled; search intelligence rebuild skipped.')->assertSuccessful();
    expect(app(MarketplaceFeatureService::class)->enabled('store'))->toBeTrue();
});


it('preserves AI preferences and blocks AI routes when the master switch is disabled', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/ai_integration', ['enabled' => false])->assertRedirect();
    foreach (['/admin/ai-providers', '/admin/ai-keyword-exclusions', '/admin/ai-content/image-prompts'] as $path) {
        $this->get($path)->assertNotFound();
    }
    $this->post('/admin/assets/1/ai-suggestions')->assertNotFound();
    $this->post('/admin/blog-posts/ai-assist')->assertNotFound();
    \Illuminate\Support\Facades\Http::fake();
    $this->postJson('/admin/ai-content/field-assistance', ['action' => 'generate', 'instructions' => 'A product title'])->assertNotFound();
    $this->postJson('/admin/ai-content/image-field-assistance', ['action' => 'prompt', 'brief' => 'Product photography'])->assertNotFound();
    $this->postJson('/support/ai-assistance', ['action' => 'rewrite', 'text' => 'Sample'])->assertForbidden();
    \Illuminate\Support\Facades\Http::assertNothingSent();
    $this->post('/admin/discovery/search-intelligence/1/analyze')->assertNotFound();
    $service = app(MarketplaceFeatureService::class);
    foreach (['ai_image_analysis', 'ai_content_studio', 'ai_search_analysis'] as $key) {
        expect($service->configured()[$key])->toBeTrue()->and($service->enabled($key))->toBeFalse();
    }
    expect($service->allowsPath('admin/blog-posts'))->toBeTrue()
        ->and($service->allowsPath('admin/assets'))->toBeTrue();
    $this->patch('/admin/feature-management/ai_integration', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->enabled('ai_content_studio'))->toBeTrue();
});

it('disables AI content and image analysis independently', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/ai_content_studio', ['enabled' => false])->assertRedirect();
    $this->get('/admin/ai-content/history')->assertNotFound();
    $this->post('/admin/blog-posts/ai-image-prompt')->assertNotFound();
    expect(app(MarketplaceFeatureService::class)->enabled('ai_image_analysis'))->toBeTrue();
    $this->patch('/admin/feature-management/ai_image_analysis', ['enabled' => false])->assertRedirect();
    $this->post('/admin/assets/1/ai-suggestions/1/apply')->assertNotFound();
    expect(app(\App\Services\AssetAiAssistantService::class)->isEnabled())->toBeFalse()
        ->and(app(MarketplaceFeatureService::class)->enabled('ai_integration'))->toBeTrue();
});

it('prevents disabled AI services from sending external requests', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/ai_integration', ['enabled' => false])->assertRedirect();
    \Illuminate\Support\Facades\Http::fake();
    expect(fn () => app(\App\Services\Ai\AiTextGateway::class)->generate('image_prompt', 'Test'))->toThrow(\RuntimeException::class);
    expect(fn () => app(\App\Services\AssetAiAssistantService::class)->analyze('unused'))->toThrow(\RuntimeException::class);
    expect(fn () => app(\App\Services\SearchIntelligence\SearchTermAiService::class)->analyze(new \App\Models\SearchTerm))->toThrow(\RuntimeException::class);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('skips optional search AI while retaining ordinary search aggregation', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/ai_search_analysis', ['enabled' => false])->assertRedirect();
    \Illuminate\Support\Facades\Http::fake();
    $this->post('/admin/discovery/search-intelligence/1/analyze')->assertNotFound();
    $this->artisan('discovery:rebuild-search-intelligence --analyze-ai')->expectsOutput('AI search term analysis is disabled; AI requests skipped.')->assertSuccessful();
    expect(app(MarketplaceFeatureService::class)->enabled('marketplace_intelligence'))->toBeTrue();
    \Illuminate\Support\Facades\Http::assertNothingSent();
});


it('disables support routes and ticket-backed contact requests', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/support_tickets', ['enabled' => false])->assertRedirect();
    foreach (['/support', '/support/create', '/support/tickets', '/admin/support/dashboard'] as $path) {
        $this->get($path)->assertNotFound();
    }
    $this->post('/support', [])->assertNotFound();
    expect(app(MarketplaceFeatureService::class)->allowsPath('admin/site-settings'))->toBeTrue();
    $this->patch('/admin/feature-management/support_tickets', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->allowsPath('support'))->toBeTrue();
});

it('disables page help routes and contextual payloads', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/page_help', ['enabled' => false])->assertRedirect();
    $this->get('/admin/page-help')->assertNotFound();
    expect(app(\App\Services\PageHelp\PageHelpContext::class)->forRequest(request()))->toBeNull();
});

it('blocks public registration without disabling login or user management', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $this->patch('/admin/feature-management/customer_registration', ['enabled' => false])->assertRedirect();
    auth()->logout();
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
    expect(app(MarketplaceFeatureService::class)->allowsPath('login'))->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->allowsPath('admin/users'))->toBeTrue()
        ->and(app(MarketplaceFeatureService::class)->allowsPath('forgot-password'))->toBeTrue();
});

it('suppresses optional customer notifications without suppressing transactional categories', function (): void {
    $admin = marketplaceFeatureAdmin();
    $this->actingAs($admin)->patch('/admin/feature-management/customer_notifications', ['enabled' => false])->assertRedirect();
    \Illuminate\Support\Facades\Notification::fake();
    $service = app(\App\Services\Notifications\CustomerNotificationService::class);
    $service->send($admin, 'discovery', 'Optional', 'Optional');
    expect($service->sendOnce($admin, 'test', 'test', 'wish_lists', 'Optional', 'Optional'))->toBeFalse();
    \Illuminate\Support\Facades\Notification::assertNothingSent();
    $service->send($admin, 'security', 'Security', 'Security');
    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\CustomerAccountNotification::class);
    $scanner = app(\App\Services\Notifications\CustomerDiscoveryNotificationService::class);
    expect($scanner->scanWishLists())->toBe(['checked' => 0, 'sent' => 0, 'updated' => 0])
        ->and($scanner->sendInterestMatches())->toBe(['users' => 0, 'sent' => 0]);
    expect(app(MarketplaceFeatureService::class)->allowsPath('account/notifications'))->toBeTrue();
});

it('categorizes every feature once and defines dependency-complete website presets', function (): void {
    $service = app(MarketplaceFeatureService::class);
    $keys = array_merge(...array_values($service->categories()));
    expect(count($keys))->toBe(count(array_unique($keys)));
    expect(collect($keys)->sort()->values()->all())->toBe(collect(array_keys($service->definitions()))->sort()->values()->all());
    foreach ($service->presets() as $preset) {
        expect(array_keys($preset['enabled']))->toBe(array_keys($service->definitions()));
        foreach ($preset['enabled'] as $key => $enabled) {
            if ($enabled) {
                foreach ($service->definitions()[$key]['requires'] ?? [] as $dependency) {
                    expect($preset['enabled'][$dependency])->toBeTrue();
                }
            }
        }
    }
});

it('applies a preset and audits only changed preferences while allowing customization', function (): void {
    $admin = marketplaceFeatureAdmin();
    $this->actingAs($admin)->post('/admin/feature-management/preset', ['preset' => 'basic'])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->configured())->toBe(array_fill_keys(array_keys(app(MarketplaceFeatureService::class)->definitions()), false));
    $this->assertDatabaseCount('marketplace_feature_changes', count(app(MarketplaceFeatureService::class)->definitions()));
    $this->assertDatabaseHas('marketplace_feature_changes', ['feature' => 'store', 'previous_enabled' => true, 'enabled' => false, 'actor_id' => $admin->id]);
    $this->post('/admin/feature-management/preset', ['preset' => 'basic'])->assertRedirect();
    $this->assertDatabaseCount('marketplace_feature_changes', count(app(MarketplaceFeatureService::class)->definitions()));
    $this->patch('/admin/feature-management/blog', ['enabled' => true])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->enabled('blog'))->toBeTrue();
    $this->post('/admin/feature-management/preset', ['preset' => 'full'])->assertRedirect();
    expect(in_array(false, app(MarketplaceFeatureService::class)->all(), true))->toBeFalse();
});

it('rejects invalid presets and protects preset changes with existing admin permissions', function (): void {
    $this->post('/admin/feature-management/preset', ['preset' => 'basic'])->assertRedirect();
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->post('/admin/feature-management/preset', ['preset' => 'basic'])->assertForbidden();
    $this->actingAs(marketplaceFeatureAdmin())->post('/admin/feature-management/preset', ['preset' => 'unknown'])->assertSessionHasErrors('preset');
    $this->assertDatabaseCount('marketplace_feature_changes', 0);
});

it('saves edits and applies custom presets without changing active settings until applied', function (): void {
    $admin = marketplaceFeatureAdmin();
    $this->actingAs($admin);
    $features = app(MarketplaceFeatureService::class);
    $enabled = array_fill_keys(array_keys($features->definitions()), false);
    $payload = ['label' => 'My website', 'description' => 'Custom', 'enabled' => $enabled];
    $this->post('/admin/feature-management/custom-presets', $payload)->assertRedirect();
    $id = DB::table('marketplace_custom_presets')->value('id');
    expect($features->enabled('store'))->toBeTrue();
    $payload['enabled']['blog'] = true;
    $this->put('/admin/feature-management/custom-presets/'.$id, $payload)->assertRedirect();
    $this->post('/admin/feature-management/preset', ['preset' => 'custom-'.$id])->assertRedirect();
    expect(app(MarketplaceFeatureService::class)->configured())->toBe($payload['enabled']);
    $this->assertDatabaseCount('marketplace_feature_changes', count(array_filter($payload['enabled'], fn (bool $enabled): bool => ! $enabled)));
    $this->assertDatabaseHas('marketplace_feature_changes', ['feature' => 'forms', 'previous_enabled' => true, 'enabled' => false, 'actor_id' => $admin->id]);
    $this->delete('/admin/feature-management/custom-presets/'.$id)->assertRedirect();
    $this->assertDatabaseCount('marketplace_custom_presets', 0);
    expect(app(MarketplaceFeatureService::class)->configured())->toBe($payload['enabled']);
});

it('validates imported custom preset feature keys values and names', function (): void {
    $this->actingAs(marketplaceFeatureAdmin());
    $enabled = array_fill_keys(array_keys(app(MarketplaceFeatureService::class)->definitions()), false);
    $url = '/admin/feature-management/custom-presets';
    $this->post($url, ['label' => 'Invalid', 'enabled' => ['store' => true]])->assertSessionHasErrors('enabled');
    $this->post($url, ['label' => 'Invalid', 'enabled' => array_replace($enabled, ['store' => 'false'])])->assertSessionHasErrors('enabled');
    $this->post($url, ['label' => 'Full Platform', 'enabled' => $enabled])->assertSessionHasErrors('label');
    $this->post($url, ['label' => 'Custom', 'enabled' => $enabled])->assertRedirect();
    $this->post($url, ['label' => 'Custom', 'enabled' => $enabled])->assertSessionHasErrors('label');
    $this->assertDatabaseCount('marketplace_custom_presets', 1);
});

it('restricts custom preset management to authorized administrators', function (): void {
    $url = '/admin/feature-management/custom-presets';
    $this->post($url, [])->assertRedirect();
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
    $this->post($url, [])->assertForbidden();
    $this->put($url.'/1', [])->assertForbidden();
    $this->delete($url.'/1')->assertForbidden();
});
