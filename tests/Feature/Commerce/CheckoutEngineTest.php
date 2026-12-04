<?php

use App\Commerce\Cart\CartEngine;
use App\Commerce\Checkout\CheckoutEngine;
use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Enums\OrderFulfillmentStatus;
use App\Models\Asset;
use App\Models\AssetOffering;
use App\Models\CartItem;
use App\Models\License;
use App\Models\LicenseType;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function checkoutEngineFixture(): array
{
    assertDedicatedTestDatabase();

    $user = User::query()->create([
        'name' => 'Checkout Tester',
        'email' => Str::uuid().'@example.com',
        'password' => bcrypt('password'),
        'email_verified_at' => now(),
    ]);

    $licenseType = LicenseType::query()->create([
        'name' => 'Configured Product License',
        'slug' => 'configured-product-'.Str::lower(Str::random(8)),
        'description' => 'A test checkout license.',
        'price_cents' => 2500,
        'currency' => 'USD',
        'download_limit' => 5,
        'usage_terms' => 'Testing terms.',
        'is_active' => true,
        'sort_order' => 10,
    ]);

    $asset = Asset::query()->create([
        'uuid' => (string) Str::uuid(),
        'title' => 'Configured Checkout Product',
        'slug' => 'configured-checkout-'.Str::lower(Str::random(8)),
        'asset_type' => AssetType::Product,
        'status' => AssetStatus::Published,
        'is_active' => true,
        'published_at' => now()->subMinute(),
    ]);

    $offering = AssetOffering::query()->create([
        'asset_id' => $asset->id,
        'license_type_id' => $licenseType->id,
        'name' => 'Standard Product',
        'description' => 'Standard configured product.',
        'price_cents' => 2500,
        'currency' => 'USD',
        'download_limit' => 5,
        'is_active' => true,
        'sort_order' => 10,
    ]);

    app(CartEngine::class)->addAssetLines($user, $offering, [
        ['quantity' => 2, 'selections' => []],
    ]);

    return [$user, $asset, $offering];
}

it('creates a pending order snapshot from configured asset cart lines', function () {
    [$user, $asset, $offering] = checkoutEngineFixture();

    $cartItems = CartItem::query()->where('user_id', $user->id)->get();
    $plan = app(CheckoutEngine::class)->prepareCartCheckout($user, $cartItems);

    expect($plan->order->status)->toBe(Order::STATUS_PENDING)
        ->and($plan->order->fulfillment_status)->toBe(OrderFulfillmentStatus::New)
        ->and($plan->order->commerce_version)->toBe('2.0')
        ->and($plan->order->total_cents)->toBe(5000)
        ->and($plan->order->checkout_snapshot)->toBeArray()
        ->and($plan->lineItems)->toHaveCount(1)
        ->and(data_get($plan->lineItems, '0.quantity'))->toBe(2)
        ->and(data_get($plan->lineItems, '0.price_data.unit_amount'))->toBe(2500)
        ->and($plan->metadata['order_id'])->toBe((string) $plan->order->id);

    $item = $plan->order->items()->firstOrFail();

    expect($item->asset_id)->toBe($asset->id)
        ->and($item->asset_offering_id)->toBe($offering->id)
        ->and($item->image_id)->toBeNull()
        ->and($item->quantity)->toBe(2)
        ->and($item->asset_title)->toBe($asset->title)
        ->and($item->configuration_snapshot)->toBeArray()
        ->and($item->pricing_snapshot)->toBeArray();
});

it('finalizes a configured asset order idempotently and creates a license', function () {
    [$user, $asset] = checkoutEngineFixture();

    $plan = app(CheckoutEngine::class)->prepareCartCheckout(
        $user,
        CartItem::query()->where('user_id', $user->id)->get(),
    );

    $first = app(CheckoutEngine::class)->markPaid($plan->order);
    $second = app(CheckoutEngine::class)->markPaid($plan->order);

    expect($first->status)->toBe(Order::STATUS_PAID)
        ->and($first->fulfillment_status)->toBe(OrderFulfillmentStatus::Fulfilled)
        ->and($first->fulfilled_at)->not->toBeNull()
        ->and($second->status)->toBe(Order::STATUS_PAID)
        ->and(License::query()->where('order_id', $plan->order->id)->count())->toBe(1)
        ->and(CartItem::query()->where('user_id', $user->id)->count())->toBe(0);

    $license = License::query()->where('order_id', $plan->order->id)->firstOrFail();

    expect($license->asset_id)->toBe($asset->id)
        ->and($license->image_id)->toBeNull()
        ->and($license->commerce_version)->toBe('2.0')
        ->and($license->configuration_snapshot)->toBeArray()
        ->and($license->pricing_snapshot)->toBeArray();
});


it('keeps physical purchases in the fulfillment queue without creating a download license', function () {
    [$user, $asset] = checkoutEngineFixture();
    $asset->update(['fulfillment_type' => 'physical', 'collects_shipping_address' => true, 'shipping_address_required' => true]);
    $address = \App\Commerce\Fulfillment\ShippingAddress::fromInput([
        'full_name' => 'Sample Customer', 'address_line_1' => '123 Main Street', 'city' => 'Richmond',
        'region' => 'VA', 'postal_code' => '23219', 'country_code' => 'US',
    ]);
    CartItem::where('user_id', $user->id)->firstOrFail()->update(['shipping_address_snapshot' => $address->toArray()]);
    $engine = app(CheckoutEngine::class);
    $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get());
    // Product changes after checkout must not change the purchased entitlement.
    $asset->update(['fulfillment_type' => 'digital']);
    $paid = $engine->markPaid($plan->order);
    $again = $engine->markPaid($plan->order);

    expect($paid->status)->toBe(Order::STATUS_PAID)
        ->and($paid->fulfillment_status)->toBe(OrderFulfillmentStatus::New)
        ->and($paid->fulfilled_at)->toBeNull()
        ->and($paid->items->first()->status)->toBe(\App\Models\OrderItem::STATUS_ACTIVE)
        ->and($paid->items->first()->fulfillment_type)->toBe('physical')
        ->and($paid->items->first()->shipping_address_snapshot)->toBe($address->toArray())
        ->and($paid->items->first()->included_asset_files_snapshot)->toBe([])
        ->and($paid->licenses)->toHaveCount(0)
        ->and($again->licenses)->toHaveCount(0)
        ->and($asset->fresh()->purchases_count)->toBe(1)
        ->and(CartItem::where('user_id', $user->id)->count())->toBe(0);
});

it('grants hybrid digital access without completing physical fulfillment', function () {
    [$user, $asset] = checkoutEngineFixture();
    $asset->update(['fulfillment_type' => 'hybrid']);
    $engine = app(CheckoutEngine::class);
    $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), \App\Commerce\Fulfillment\ShippingAddress::fromInput(['full_name' => 'Test Customer', 'address_line_1' => '100 Example Road', 'city' => 'Winchester', 'region' => 'VA', 'postal_code' => '22601', 'country_code' => 'US']));
    $paid = $engine->markPaid($plan->order);
    expect($paid->fulfillment_status)->toBe(OrderFulfillmentStatus::New)
        ->and($paid->fulfilled_at)->toBeNull()
        ->and($paid->licenses)->toHaveCount(1)
        ->and($paid->licenses->first()->fulfillment_type)->toBe('hybrid');
});

it('grants digital access immediately in a mixed order without fulfilling physical items', function () {
    [$user, $asset, $offering] = checkoutEngineFixture();
    $physical = $asset->replicate(['uuid', 'slug']);
    $physical->uuid = (string) Str::uuid();
    $physical->slug = 'physical-'.Str::random(8);
    $physical->fulfillment_type = 'physical';
    $physical->save();
    $physicalOffering = $offering->replicate();
    $physicalOffering->asset_id = $physical->id;
    $physicalOffering->save();
    app(CartEngine::class)->addAssetLines($user, $physicalOffering, [['quantity' => 1, 'selections' => []]]);
    $engine = app(CheckoutEngine::class);
    $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), \App\Commerce\Fulfillment\ShippingAddress::fromInput(['full_name' => 'Test Customer', 'address_line_1' => '100 Example Road', 'city' => 'Winchester', 'region' => 'VA', 'postal_code' => '22601', 'country_code' => 'US']));
    $paid = $engine->markPaid($plan->order);
    expect($paid->items)->toHaveCount(2)
        ->and($paid->licenses)->toHaveCount(1)
        ->and($paid->licenses->first()->asset_id)->toBe($asset->id)
        ->and($paid->fulfillment_status)->toBe(OrderFulfillmentStatus::New);
});

it('rejects incomplete required shipping address snapshots before checkout', function () {
    [$user, $asset] = checkoutEngineFixture();
    $asset->update(['fulfillment_type' => 'physical', 'collects_shipping_address' => true, 'shipping_address_required' => true]);
    CartItem::where('user_id', $user->id)->firstOrFail()->update(['shipping_address_snapshot' => ['full_name' => 'Sample Customer']]);
    expect(fn () => app(CheckoutEngine::class)->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get()))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(Order::where('user_id', $user->id)->count())->toBe(0);
});
