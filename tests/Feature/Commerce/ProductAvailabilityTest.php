<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Cart\CartEngine;
use App\Commerce\Checkout\CheckoutEngine;
use App\Models\Asset;
use App\Models\AssetOffering;
use App\Models\CartItem;
use App\Models\User;
use App\Services\ProductAvailabilityService;
use App\Services\ProductInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function shippingAddress(): \App\Commerce\Fulfillment\ShippingAddress
    {
        return \App\Commerce\Fulfillment\ShippingAddress::fromInput(['full_name' => 'Test Customer', 'address_line_1' => '100 Example Road', 'city' => 'Winchester', 'region' => 'VA', 'postal_code' => '22601', 'country_code' => 'US']);
    }

    private function availabilityFixture(): array
    {
        $asset = Asset::factory()->published()->create(['fulfillment_type' => 'physical', 'allows_quantity' => true]);
        $offering = AssetOffering::factory()->legacyFixedPrice()->create(['asset_id' => $asset->id]);
        $group = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_required' => true, 'is_active' => true]);
        $medium = $group->values()->create(['label' => 'Medium', 'value' => 'M', 'is_active' => true]);
        $large = $group->values()->create(['label' => 'Large', 'value' => 'L', 'is_active' => true]);
        $asset->configurationGroups()->create(['name' => 'Name', 'code' => 'name', 'display_type' => 'text', 'is_active' => true]);
        $service = app(ProductInventoryService::class);
        $variant = $service->createVariant($asset, ['sku' => 'TEST-M', 'inventory_mode' => 'stocked', 'option_value_ids' => [$medium->id]]);
        $service->adjust($asset, $variant->id, 2, 'Opening', null);
        return [$asset, $offering, $variant, $large, User::factory()->create()];
    }

    public function test_cart_aggregates_personalized_lines_and_rolls_back_excess_quantity(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $cart = app(CartEngine::class);
        $cart->addAssetLines($user, $offering, [['quantity' => 1, 'selections' => ['size' => 'M', 'name' => 'One']]]);
        try {
            $cart->addAssetLines($user, $offering, [['quantity' => 2, 'selections' => ['size' => 'M', 'name' => 'Two']]]);
            $this->fail('Expected stock validation');
        } catch (ValidationException $e) { $this->assertArrayHasKey('cart', $e->errors()); }
        $this->assertSame(1, CartItem::where('user_id', $user->id)->count());
        $this->assertSame(2, $variant->fresh()->on_hand);
    }

    public function test_unconfigured_and_retired_combinations_are_unavailable_but_made_to_order_is_available(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $availability = app(ProductAvailabilityService::class);
        $service = app(ProductInventoryService::class);
        $new = $service->createVariant($asset, ['sku' => 'TEST-L', 'inventory_mode' => 'made_to_order', 'option_value_ids' => [$large->id]]);
        $this->assertSame('made_to_order', $availability->match($availability->catalog($asset->fresh()), ['size' => 'L'])['mode']);
        $service->updateVariant($asset, $new->id, ['sku' => $new->sku, 'inventory_mode' => 'made_to_order', 'is_active' => false]);
        $this->expectException(ValidationException::class);
        $availability->match($availability->catalog($asset->fresh()), ['size' => 'L']);
    }

    public function test_checkout_rechecks_stock_after_cart_was_created(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 2, 'selections' => ['size' => 'M']]]);
        app(ProductInventoryService::class)->adjust($asset, $variant->id, -1, 'Damaged', null);
        $this->expectException(ValidationException::class);
        app(CheckoutEngine::class)->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
    }

    public function test_variant_dimensions_are_persisted_and_incompatible_skus_rejected(): void
    {
        [$asset] = $this->availabilityFixture();
        $this->assertSame([$asset->configurationGroups()->where('code', 'size')->firstOrFail()->id], $asset->fresh()->inventory_group_ids);
        $this->expectException(ValidationException::class);
        app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'INVALID-BASE', 'inventory_mode' => 'unlimited']);
    }

    public function test_quantity_update_and_other_offerings_cannot_bypass_stock(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $cart = app(CartEngine::class);
        $cart->addAssetLines($user, $offering, [['quantity' => 2, 'selections' => ['size' => 'M']]]);
        $item = CartItem::where('user_id', $user->id)->firstOrFail();
        try { $cart->updateAssetQuantity($item, 3); $this->fail('Expected quantity rejection'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('cart', $e->errors()); }
        $this->assertSame(2, $item->fresh()->quantity);
        $other = AssetOffering::factory()->legacyFixedPrice()->create(['asset_id' => $asset->id]);
        $this->expectException(ValidationException::class);
        $cart->addAssetLines($user, $other, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
    }
    public function test_demo_seeder_is_repeatable_and_exposes_no_internal_sku_identifiers(): void
    {
        \Illuminate\Support\Facades\Storage::fake('asset-files');
        $this->seed(\Database\Seeders\StorefrontInventoryDemoSeeder::class);
        $this->seed(\Database\Seeders\StorefrontInventoryDemoSeeder::class);
        $asset = Asset::where('slug', 'storefront-inventory-demo')->firstOrFail();
        $catalog = app(ProductAvailabilityService::class)->publicCatalog($asset);
        $this->assertTrue($catalog['valid']);
        $this->assertCount(4, $catalog['variants']);
        $this->assertArrayNotHasKey('sku', $catalog['variants'][0]);
        $this->assertArrayNotHasKey('id', $catalog['variants'][0]);
        $this->assertSame('published', $asset->status->value);
    }

    public function test_checkout_reserves_stock_across_customers_and_personalized_lines(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $other = User::factory()->create();
        $cart = app(CartEngine::class);
        $cart->addAssetLines($user, $offering, [
            ['quantity' => 1, 'selections' => ['size' => 'M', 'name' => 'One']],
            ['quantity' => 1, 'selections' => ['size' => 'M', 'name' => 'Two']],
        ]);
        $cart->addAssetLines($other, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        $engine = app(CheckoutEngine::class);
        $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        $this->assertSame(2, $variant->fresh()->on_hand);
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $plan->order->id, 'product_variant_id' => $variant->id, 'quantity' => 2, 'status' => 'reserved']);
        $this->assertSame(0, app(ProductAvailabilityService::class)->match(app(ProductAvailabilityService::class)->catalog($asset->fresh()), ['size' => 'M'])['available']);
        try {
            $engine->prepareCartCheckout($other, CartItem::where('user_id', $other->id)->get(), $this->shippingAddress());
            $this->fail('Expected stock reservation validation');
        } catch (ValidationException $e) { $this->assertArrayHasKey('cart', $e->errors()); }
        $this->assertDatabaseMissing('orders', ['user_id' => $other->id]);
    }

    public function test_paid_order_consumes_reservation_and_records_sale_once(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        $engine = app(CheckoutEngine::class);
        $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        $engine->markPaid($plan->order);
        $engine->markPaid($plan->order);
        $engine->closeUnpaid($plan->order, true); // a stale expiration cannot reverse a sale
        $this->assertSame(1, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(1, $variant->movements()->where('quantity_delta', -1)->count());
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $plan->order->id, 'status' => 'consumed']);
        $this->assertSame('paid', $plan->order->fresh()->status);
    }

    public function test_expiration_releases_stock_once_and_keeps_cart(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 2, 'selections' => ['size' => 'M']]]);
        $engine = app(CheckoutEngine::class);
        $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        $engine->closeUnpaid($plan->order, true);
        $engine->closeUnpaid($plan->order, true);
        $this->assertSame(2, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(1, $variant->movements()->count());
        $this->assertSame(1, CartItem::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $plan->order->id, 'status' => 'released']);
        $this->assertSame('canceled', $plan->order->fresh()->status);
        $this->expectException(\LogicException::class);
        $engine->markPaid($plan->order);
    }

    public function test_stock_adjustments_cannot_remove_reserved_inventory(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        app(CheckoutEngine::class)->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        $service = app(ProductInventoryService::class);
        $service->adjust($asset, $variant->id, -1, 'Unreserved stock damaged', null);
        try {
            $service->adjust($asset, $variant->id, -1, 'Reserved stock damaged', null);
            $this->fail('Expected reserved stock protection');
        } catch (ValidationException $e) { $this->assertArrayHasKey('delta', $e->errors()); }
        $this->assertSame(1, $variant->fresh()->on_hand);
        $this->assertSame(1, $variant->fresh()->reserved_quantity);
    }

    public function test_made_to_order_does_not_reserve_finished_stock(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $made = app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'TEST-MADE-L', 'inventory_mode' => 'made_to_order', 'option_value_ids' => [$large->id]]);
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 5, 'selections' => ['size' => 'L']]]);
        $engine = app(CheckoutEngine::class);
        $plan = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        $this->assertDatabaseMissing('product_stock_reservations', ['order_id' => $plan->order->id]);
        $engine->markPaid($plan->order);
        $this->assertSame(0, $made->fresh()->on_hand);
        $this->assertSame(0, $made->fresh()->reserved_quantity);
    }

    public function test_signed_expiration_recovers_session_id_and_releases_stock(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        $plan = app(CheckoutEngine::class)->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress());
        config(['stripe.webhook_secret' => 'whsec_reservation_test']);
        $payload = json_encode([
            'id' => 'evt_reservation_test', 'object' => 'event', 'type' => 'checkout.session.expired',
            'data' => ['object' => ['id' => 'cs_reservation_test', 'object' => 'checkout.session',
                'metadata' => $plan->metadata, 'amount_total' => $plan->totalCents, 'currency' => strtolower($plan->currency),
                'payment_status' => 'unpaid']],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_reservation_test');
        $request = \Illuminate\Http\Request::create('/stripe/webhook', 'POST', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature], $payload);
        $controller = app(\App\Http\Controllers\StripeWebhookController::class);
        $this->assertSame(200, $controller($request)->getStatusCode());
        $this->assertSame(200, $controller($request)->getStatusCode());
        $this->assertSame('cs_reservation_test', $plan->order->fresh()->stripe_checkout_session_id);
        $this->assertSame('canceled', $plan->order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }
    private function reconciliationFixture(): array
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        app(CartEngine::class)->addAssetLines($user, $offering, [['quantity' => 2, 'selections' => ['size' => 'M']]]);
        $order = app(CheckoutEngine::class)->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress())->order;
        $order->update(['stripe_checkout_session_id' => 'cs_reconciliation_test']);
        $session = (object) [
            'id' => $order->stripe_checkout_session_id, 'mode' => 'payment',
            'metadata' => (object) app(\App\Commerce\Checkout\StripeMetadataBuilder::class)->forOrder($order, 'cart'),
            'amount_total' => $order->total_cents, 'currency' => strtolower($order->currency),
            'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_reconciliation_test',
        ];
        return [$order, $variant, $session];
    }

    public function test_reconciliation_recovers_paid_order_once(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        $this->mock(\App\Services\InventoryPaymentGateway::class)->shouldReceive('retrieve')->once()->with($session->id)->andReturn($session);
        $service = app(\App\Services\InventoryPaymentReconciliation::class);
        $this->assertSame('paid', $service->run($order));
        $this->assertSame('already_resolved', $service->run($order));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(0, CartItem::where('user_id', $order->user_id)->count());
        $this->assertDatabaseHas('inventory_reconciliation_events', ['order_id' => $order->id, 'result' => 'paid']);
    }

    public function test_reconciliation_releases_only_after_verified_expiration(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        $session->status = 'open'; $session->payment_status = 'unpaid'; $session->payment_intent = null;
        $expired = clone $session; $expired->status = 'expired';
        $gateway = $this->mock(\App\Services\InventoryPaymentGateway::class);
        $gateway->shouldReceive('retrieve')->twice()->andReturn($session);
        $gateway->shouldReceive('expire')->once()->with($session->id)->andReturn($expired);
        $service = app(\App\Services\InventoryPaymentReconciliation::class);
        $this->assertSame('open', $service->run($order));
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
        $this->assertSame('released', $service->run($order, true));
        $this->assertSame(2, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame('canceled', $order->fresh()->status);
    }

    public function test_reconciliation_rejects_mismatched_amount_and_retains_stock(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        $session->amount_total++;
        $this->mock(\App\Services\InventoryPaymentGateway::class)->shouldReceive('retrieve')->once()->andReturn($session);
        $this->assertSame('verification_failed', app(\App\Services\InventoryPaymentReconciliation::class)->run($order));
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
    }

    public function test_reconciliation_preserves_unknown_and_processing_payments(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        $session->payment_status = 'unpaid';
        $this->mock(\App\Services\InventoryPaymentGateway::class)->shouldReceive('retrieve')->once()->andReturn($session);
        $service = app(\App\Services\InventoryPaymentReconciliation::class);
        $this->assertSame('review_required', $service->run($order, true));
        $order->update(['stripe_checkout_session_id' => null]);
        $this->assertSame('review_required', $service->run($order));
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
    }

    public function test_two_orders_sharing_one_sku_resolve_independently(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $other = User::factory()->create();
        $cart = app(CartEngine::class);
        $engine = app(CheckoutEngine::class);
        $cart->addAssetLines($user, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        $cart->addAssetLines($other, $offering, [['quantity' => 1, 'selections' => ['size' => 'M']]]);
        $first = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress())->order;
        $second = $engine->prepareCartCheckout($other, CartItem::where('user_id', $other->id)->get(), $this->shippingAddress())->order;
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
        $engine->markPaid($first);
        $this->assertSame(1, $variant->fresh()->on_hand);
        $this->assertSame(1, $variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $second->id, 'status' => 'reserved']);
        $this->assertSame(1, CartItem::where('user_id', $other->id)->count());
        $engine->closeUnpaid($second, true);
        $this->assertSame(1, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $first->id, 'status' => 'consumed']);
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $second->id, 'status' => 'released']);
        $this->assertSame(1, CartItem::where('user_id', $other->id)->count());
    }

    public function test_mixed_inventory_modes_complete_one_order_without_reserving_made_to_order_stock(): void
    {
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $made = app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'MIXED-MADE-L', 'inventory_mode' => 'made_to_order', 'option_value_ids' => [$large->id]]);
        app(CartEngine::class)->addAssetLines($user, $offering, [
            ['quantity' => 1, 'selections' => ['size' => 'M']],
            ['quantity' => 3, 'selections' => ['size' => 'L']],
        ]);
        $engine = app(CheckoutEngine::class);
        $order = $engine->prepareCartCheckout($user, CartItem::where('user_id', $user->id)->get(), $this->shippingAddress())->order;
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(1, $variant->fresh()->reserved_quantity);
        $this->assertDatabaseMissing('product_stock_reservations', ['order_id' => $order->id, 'product_variant_id' => $made->id]);
        $engine->markPaid($order);
        $this->assertSame(1, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(0, $made->fresh()->on_hand);
        $this->assertSame(0, $made->fresh()->reserved_quantity);
        $this->assertSame(0, CartItem::where('user_id', $user->id)->count());
        $this->assertSame('paid', $order->fresh()->status);
    }

    private function deliverInventoryWebhook(object $session, string $type, string $signingSecret): int
    {
        $payload = json_encode([
            'id' => 'evt_inventory_integration', 'object' => 'event', 'type' => $type,
            'data' => ['object' => array_merge((array) $session, ['object' => 'checkout.session'])],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $signingSecret);
        $request = \Illuminate\Http\Request::create('/stripe/webhook', 'POST', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature], $payload);
        return app(\App\Http\Controllers\StripeWebhookController::class)($request)->getStatusCode();
    }

    public function test_signed_payment_webhook_clears_cart_and_consumes_stock_once(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        config(['stripe.webhook_secret' => 'whsec_inventory_integration']);
        $this->assertSame(200, $this->deliverInventoryWebhook($session, 'checkout.session.completed', 'whsec_inventory_integration'));
        $this->assertSame(200, $this->deliverInventoryWebhook($session, 'checkout.session.completed', 'whsec_inventory_integration'));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame($session->payment_intent, $order->fresh()->stripe_payment_intent_id);
        $this->assertSame(0, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(1, $variant->movements()->where('quantity_delta', -2)->count());
        $this->assertSame(0, CartItem::where('user_id', $order->user_id)->count());
        $this->assertDatabaseHas('product_stock_reservations', ['order_id' => $order->id, 'status' => 'consumed']);
    }

    public function test_rejected_webhook_leaves_reservation_intact_until_verified_recovery(): void
    {
        [$order, $variant, $session] = $this->reconciliationFixture();
        config(['stripe.webhook_secret' => 'whsec_inventory_integration']);
        $this->assertSame(400, $this->deliverInventoryWebhook($session, 'checkout.session.completed', 'whsec_wrong_secret'));
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
        $this->assertSame(2, $variant->fresh()->on_hand);
        $this->assertSame(2, $variant->fresh()->reserved_quantity);
        $this->assertSame(1, CartItem::where('user_id', $order->user_id)->count());
        $this->mock(\App\Services\InventoryPaymentGateway::class)->shouldReceive('retrieve')->once()->with($session->id)->andReturn($session);
        $this->assertSame('paid', app(\App\Services\InventoryPaymentReconciliation::class)->run($order));
        $this->assertSame(200, $this->deliverInventoryWebhook($session, 'checkout.session.completed', 'whsec_inventory_integration'));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->on_hand);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        $this->assertSame(1, $variant->movements()->where('quantity_delta', -2)->count());
        $this->assertSame(0, CartItem::where('user_id', $order->user_id)->count());
    }
    public function test_pickup_checkout_reserves_and_consumes_stock_once(): void
    {
        config(['shipping.pickup_enabled'=>true,'shipping.enabled'=>true]);
        [$asset, $offering, $variant, $large, $user] = $this->availabilityFixture();
        $asset->pickup_enabled = true; $asset->save();
        $id = \Illuminate\Support\Facades\DB::table('pickup_locations')->insertGetId(['name'=>'Studio','address'=>'Example Road','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        app(CartEngine::class)->addAssetLines($user,$offering,[['quantity'=>1,'selections'=>['size'=>'M']]]);
        $items=CartItem::where('user_id',$user->id)->get();
        $engine=app(CheckoutEngine::class);
        $plan=$engine->prepareCartCheckout($user,$items,null,null,(int)$items->sum('line_total_cents'),$id);
        $this->assertSame(2,$variant->fresh()->on_hand);
        $this->assertSame(1,$variant->fresh()->reserved_quantity);
        $this->assertSame(0,$plan->order->shipping_cents);
        $engine->markPaid($plan->order); $engine->markPaid($plan->order);
        $this->assertSame(1,$variant->fresh()->on_hand);
        $this->assertSame(0,$variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('product_stock_reservations',['order_id'=>$plan->order->id,'status'=>'consumed']);
        $this->assertSame(0,CartItem::where('user_id',$user->id)->count());
    }
}
