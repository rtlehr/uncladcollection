<?php

use App\Models\Asset;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\User;
use App\Services\Cms\DynamicBlockContent;
use App\Services\MarketplaceFeatureService;

it('loads only featured discoverable products and respects the item limit', function () {
    $first = Asset::factory()->discoverable()->create(['is_featured' => true, 'sort_order' => 0]);
    Asset::factory()->discoverable()->create(['is_featured' => true, 'sort_order' => 1]);
    Asset::factory()->discoverable()->create(['is_featured' => false]);
    Asset::factory()->create(['is_featured' => true]);
    $service = app(DynamicBlockContent::class);
    expect($service->items('featured_products', 1))->toHaveCount(1)
        ->and($service->items('featured_products', 1)[0]['id'])->toBe($first->id)
        ->and($service->items('featured_products'))->toHaveCount(2);
});

it('returns active collections and currently published articles only', function () {
    $collection = Collection::create(['name' => 'Visible', 'slug' => 'visible', 'is_active' => true, 'sort_order' => 0]);
    Collection::create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false, 'sort_order' => 0]);
    $user = User::factory()->create();
    $base = ['user_id' => $user->id, 'content' => 'Content', 'status' => 'published', 'is_active' => true, 'published_at' => now()->subDay()];
    $article = BlogPost::create([...$base, 'title' => 'Visible article', 'slug' => 'visible-article']);
    BlogPost::create([...$base, 'title' => 'Draft', 'slug' => 'draft-article', 'status' => 'draft']);
    BlogPost::create([...$base, 'title' => 'Future', 'slug' => 'future-article', 'published_at' => now()->addDay()]);
    BlogPost::create([...$base, 'title' => 'Expired', 'slug' => 'expired-article', 'expires_at' => now()->subHour()]);
    $service = app(DynamicBlockContent::class);
    expect(array_column($service->items('featured_collections'), 'id'))->toBe([$collection->id])
        ->and(array_column($service->items('latest_articles'), 'id'))->toBe([$article->id]);
});

it('does not supply dynamic content when its required features are disabled', function () {
    $user = User::factory()->create();
    $features = app(MarketplaceFeatureService::class);
    $features->update('store', false, $user->id);
    $features->update('blog', false, $user->id);
    $service = app(DynamicBlockContent::class);
    expect($service->previewCatalog())->toBe([])
        ->and($service->items('featured_products'))->toBe([])
        ->and($service->items('latest_articles'))->toBe([]);
});
