<?php

use App\Commerce\Checkout\CheckoutEngine;
use App\Commerce\Fulfillment\ShippingAddress;
use App\Models\Asset;
use App\Models\AssetOffering;
use App\Models\CartItem;
use App\Models\CustomerShippingAddress;
use App\Models\Order;
use App\Models\User;
use App\Services\Account\ShippingAddressBook;
use App\Services\StripeCheckoutService;
use Inertia\Testing\AssertableInertia as Assert;
use Stripe\Checkout\Session;

function checkoutShippingPayload(): array
{
    return ['full_name' => 'Test Customer', 'address_line_1' => '100 Example Road', 'city' => 'Winchester', 'region' => 'VA', 'postal_code' => '22601', 'country_code' => 'US'];
}

function checkoutShippingOffering(string $type = 'physical'): AssetOffering
{
    $asset = Asset::factory()->published()->create(['fulfillment_type' => $type, 'collects_shipping_address' => $type !== 'digital', 'shipping_address_required' => $type !== 'digital']);
    return AssetOffering::factory()->legacyFixedPrice()->create(['asset_id' => $asset->id]);
}

function addCheckoutShippingLine(AssetOffering $offering): void
{
    test()->post(route('cart.items.store'), ['asset_offering_id' => $offering->id, 'lines' => [['quantity' => 1, 'selections' => []]]])->assertRedirect()->assertSessionHasNoErrors();
}

// Exercise the real order/snapshot engine without opening an external Stripe session.
function mockShippingStripe(): void
{
    test()->mock(StripeCheckoutService::class, function ($mock) {
        $mock->shouldReceive('createCartCheckoutSession')->andReturnUsing(function ($user, $items, $address, $method = null, $total = null, $pickup = null) {
            app(CheckoutEngine::class)->prepareCartCheckout($user, $items, $address, $method, $total, $pickup);
            return Session::constructFrom(['id' => 'cs_test_shipping', 'url' => 'https://example.com/checkout']);
        });
    });
}

it('adds physical merchandise without an address and requires shipping only at checkout', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering());
    expect(CartItem::where('user_id', $user->id)->firstOrFail()->shipping_address_snapshot)->toBeNull();
    $this->withoutVite()->get(route('cart.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Cart/Index')->where('requiresShipping', true));
    $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldNotReceive('createCartCheckoutSession'));
    $this->post(route('cart.checkout'))->assertSessionHasErrors('address');
    $this->post(route('cart.checkout'), ['address' => array_replace(checkoutShippingPayload(), ['country_code' => 'CA'])])->assertSessionHasErrors('address.country_code');
    expect(Order::where('user_id', $user->id)->count())->toBe(0);
});

it('offers only owned saved addresses and rejects another customer address at checkout', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $book = app(ShippingAddressBook::class);
    $own = $book->save($user, ['address' => checkoutShippingPayload()]);
    $foreign = $book->save($other, ['address' => checkoutShippingPayload()]);
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering());
    $this->withoutVite()->get(route('cart.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('savedAddresses', 1)->where('savedAddresses.0.id', $own->id)->where('savedAddresses.0.is_default', true));
    $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldNotReceive('createCartCheckoutSession'));
    $this->post(route('cart.checkout'), ['saved_address_id' => $foreign->id])->assertNotFound();
    expect(Order::where('user_id', $user->id)->count())->toBe(0);
});

it('copies one saved address into physical and hybrid order snapshots but not digital items', function () {
    $user = User::factory()->create();
    $book = app(ShippingAddressBook::class);
    $saved = $book->save($user, ['address' => checkoutShippingPayload()]);
    $this->actingAs($user);
    foreach (['physical', 'hybrid', 'digital'] as $type) addCheckoutShippingLine(checkoutShippingOffering($type));
    mockShippingStripe();
    $this->post(route('cart.checkout'), ['saved_address_id' => $saved->id])->assertRedirect('https://example.com/checkout');
    $order = Order::where('user_id', $user->id)->firstOrFail();
    $expected = [...ShippingAddress::fromInput(checkoutShippingPayload())->toArray(), 'snapshot_version' => 1];
    $book->save($user, ['address' => array_replace(checkoutShippingPayload(), ['city' => 'Richmond'])], $saved->id);
    foreach ($order->items as $item) {
        expect($item->shipping_address_snapshot)->toBe($item->fulfillment_type === 'digital' ? null : $expected);
    }
    foreach ($order->checkout_snapshot['items'] as $item) {
        expect($item['shipping_address'])->toBe($item['fulfillment_type'] === 'digital' ? null : $expected);
    }
    expect(CartItem::where('user_id', $user->id)->whereNotNull('shipping_address_snapshot')->count())->toBe(0);
});

it('saves new checkout addresses only with consent and avoids duplicate saves', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering());
    mockShippingStripe();
    $this->post(route('cart.checkout'), ['address' => checkoutShippingPayload()])->assertRedirect('https://example.com/checkout');
    expect(CustomerShippingAddress::where('user_id', $user->id)->count())->toBe(0);
    $this->post(route('cart.checkout'), ['address' => checkoutShippingPayload(), 'save_address' => '1', 'nickname' => 'Home'])->assertRedirect('https://example.com/checkout');
    $this->post(route('cart.checkout'), ['address' => checkoutShippingPayload(), 'save_address' => '1', 'nickname' => 'Home'])->assertRedirect('https://example.com/checkout');
    $records = CustomerShippingAddress::where('user_id', $user->id)->get();
    expect($records)->toHaveCount(1)->and($records->first()->is_default)->toBeTrue()->and($records->first()->nickname)->toBe('Home');
});

it('skips address collection and saving for digital only carts', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering('digital'));
    $this->withoutVite()->get(route('cart.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('requiresShipping', false)->has('savedAddresses', 0));
    mockShippingStripe();
    $this->post(route('cart.checkout'))->assertRedirect('https://example.com/checkout');
    expect(Order::where('user_id', $user->id)->firstOrFail()->items()->firstOrFail()->shipping_address_snapshot)->toBeNull();
});

it('offers a previously entered cart address without silently saving it', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $offering = checkoutShippingOffering();
    $this->post(route('cart.items.store'), ['asset_offering_id' => $offering->id, 'lines' => [['quantity' => 1]], 'shipping_address' => checkoutShippingPayload()])->assertRedirect()->assertSessionHasNoErrors();
    $this->withoutVite()->get(route('cart.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('legacyAddress.city', 'Winchester')->where('multipleLegacyAddresses', false));
    expect(CustomerShippingAddress::where('user_id', $user->id)->count())->toBe(0);
});

it('quotes shipping per profile and excludes digital merchandise from free shipping thresholds', function () {
    config(['shipping.preview_enabled' => true]);
    $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
    $user = User::factory()->create();
    $this->actingAs($user);
    $art = DB::table('shipping_profiles')->where('name','[DEMO] Artwork')->value('id');
    $large = DB::table('shipping_profiles')->where('name','[DEMO] Large packages')->value('id');
    $offering = checkoutShippingOffering();
    DB::table('assets')->where('id',$offering->asset_id)->update(['shipping_profile_id'=>$art]);
    addCheckoutShippingLine($offering);
    $other = checkoutShippingOffering();
    DB::table('assets')->where('id',$other->asset_id)->update(['shipping_profile_id'=>$large]);
    addCheckoutShippingLine($other);
    $digital = checkoutShippingOffering('digital');
    addCheckoutShippingLine($digital);
    DB::table('cart_items')->where('asset_id',$digital->asset_id)->update(['line_total_cents'=>100000]);
    $this->postJson(route('cart.shipping-quote'),['region'=>'Virginia'])->assertOk()
        ->assertJsonPath('methods.0.code','standard')->assertJsonPath('methods.0.cost_cents',2898);
    DB::table('cart_items')->where('asset_id',$offering->asset_id)->update(['line_total_cents'=>7500]);
    $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertOk()->assertJsonPath('methods.0.cost_cents',2199);
    $this->postJson(route('cart.shipping-quote'),['region'=>'AK'])->assertOk()->assertJsonPath('methods.0.cost_cents',5498);
});

it('rejects unavailable zones profiles and methods in shipping preview', function () {
    config(['shipping.preview_enabled'=>true]);
    $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    $offering = checkoutShippingOffering();
    addCheckoutShippingLine($offering);
    $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertUnprocessable()->assertJsonValidationErrors('shipping');
    $profile = DB::table('shipping_profiles')->where('name','[DEMO] Artwork')->value('id');
    DB::table('assets')->where('id',$offering->asset_id)->update(['shipping_profile_id'=>$profile]);
    $this->postJson(route('cart.shipping-quote'),['region'=>'ZZ'])->assertUnprocessable()->assertJsonValidationErrors('shipping');
    DB::table('shipping_rates')->where('shipping_profile_id',$profile)->update(['is_active'=>false]);
    $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertUnprocessable()->assertJsonValidationErrors('shipping');
});

it('blocks physical payment while shipping preview is enabled before creating an order', function () {
    config(['shipping.preview_enabled'=>true]);
    $user = User::factory()->create();
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering());
    $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldNotReceive('createCartCheckoutSession'));
    $this->post(route('cart.checkout'),['address'=>checkoutShippingPayload()])->assertSessionHasErrors('cart');
    expect(Order::where('user_id',$user->id)->count())->toBe(0);
    $items = CartItem::where('user_id',$user->id)->get();
    expect(fn () => app(CheckoutEngine::class)->prepareCartCheckout($user,$items,ShippingAddress::fromInput(checkoutShippingPayload())))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('allows digital checkout during preview and disables quote endpoint by default', function () {
    $this->actingAs(User::factory()->create());
    config(['shipping.preview_enabled'=>false]);
    $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertNotFound();
    config(['shipping.preview_enabled'=>true]);
    addCheckoutShippingLine(checkoutShippingOffering('digital'));
    $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertOk()->assertJsonPath('methods',[]);
    mockShippingStripe();
    $this->post(route('cart.checkout'))->assertRedirect('https://example.com/checkout');
});


it('includes server-calculated shipping in the order and Stripe line items and preserves the rate snapshot', function () {
    config(['shipping.enabled'=>true, 'shipping.preview_enabled'=>true]);
    $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
    $user = User::factory()->create();
    $this->actingAs($user);
    $offering = checkoutShippingOffering();
    $profile = DB::table('shipping_profiles')->where('name','[DEMO] Artwork')->value('id');
    DB::table('assets')->where('id',$offering->asset_id)->update(['shipping_profile_id'=>$profile]);
    addCheckoutShippingLine($offering);
    $items = CartItem::where('user_id',$user->id)->get();
    $subtotal = (int) $items->sum('line_total_cents');
    $quote = $this->postJson(route('cart.shipping-quote'),['region'=>'VA'])->assertOk()->json('methods.0');
    $plan = app(CheckoutEngine::class)->prepareCartCheckout($user,$items,ShippingAddress::fromInput(checkoutShippingPayload()),$quote['code'],$subtotal+$quote['cost_cents']);
    expect($plan->order->shipping_cents)->toBe($quote['cost_cents'])
        ->and($plan->totalCents)->toBe($subtotal+$quote['cost_cents'])
        ->and(collect($plan->lineItems)->sum(fn ($line) => $line['quantity']*$line['price_data']['unit_amount']))->toBe($plan->totalCents);
    DB::table('shipping_rates')->where('shipping_profile_id',$profile)->update(['base_cents'=>9999]);
    expect($plan->order->fresh()->shipping_method_snapshot)->toBe($quote);
});

it('rejects stale totals and invalid shipping methods before creating orders', function () {
    config(['shipping.enabled'=>true]);
    $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
    $user = User::factory()->create();
    $this->actingAs($user);
    $offering = checkoutShippingOffering();
    $profile = DB::table('shipping_profiles')->where('name','[DEMO] Artwork')->value('id');
    DB::table('assets')->where('id',$offering->asset_id)->update(['shipping_profile_id'=>$profile]);
    addCheckoutShippingLine($offering);
    mockShippingStripe();
    foreach (['standard','unknown'] as $method) {
        $this->post(route('cart.checkout'),['address'=>checkoutShippingPayload(),'shipping_method'=>$method,'quoted_total_cents'=>0])->assertSessionHasErrors('shipping');
    }
    expect(Order::where('user_id',$user->id)->count())->toBe(0);
});

it('does not charge shipping for digital orders when paid shipping is enabled', function () {
    config(['shipping.enabled'=>true]);
    $user = User::factory()->create();
    $this->actingAs($user);
    addCheckoutShippingLine(checkoutShippingOffering('digital'));
    mockShippingStripe();
    $this->post(route('cart.checkout'))->assertRedirect('https://example.com/checkout');
    $order = Order::where('user_id',$user->id)->firstOrFail();
    expect($order->shipping_cents)->toBe(0)->and($order->shipping_method_snapshot)->toBeNull()->and($order->total_cents)->toBe($order->subtotal_cents);
});

function pickupTestLocation(): int
{
    return DB::table('pickup_locations')->insertGetId(['name'=>'Test studio','address'=>'100 Example Road, Winchester, VA','hours'=>'By appointment','instructions'=>'Wait for confirmation','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
}

it('allows eligible pickup checkout without an address and preserves the original pickup location', function () {
    config(['shipping.pickup_enabled'=>true,'shipping.enabled'=>true]);
    $user = User::factory()->create();
    $this->actingAs($user);
    $offering = checkoutShippingOffering('hybrid');
    DB::table('assets')->where('id',$offering->asset_id)->update(['pickup_enabled'=>true]);
    addCheckoutShippingLine($offering);
    addCheckoutShippingLine(checkoutShippingOffering('digital'));
    $id = pickupTestLocation();
    $this->withoutVite()->get(route('cart.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('pickupLocations',1)->where('pickupLocations.0.id',$id));
    $total = (int) CartItem::where('user_id',$user->id)->sum('line_total_cents');
    mockShippingStripe();
    $this->post(route('cart.checkout'), ['pickup_location_id'=>$id,'quoted_total_cents'=>$total])->assertRedirect('https://example.com/checkout');
    $order = Order::where('user_id',$user->id)->firstOrFail();
    expect($order->shipping_cents)->toBe(0)->and($order->total_cents)->toBe($total)->and($order->shipping_method_snapshot['pickup']['name'])->toBe('Test studio');
    foreach ($order->items as $item) expect($item->shipping_address_snapshot)->toBeNull();
    DB::table('pickup_locations')->where('id',$id)->update(['name'=>'Changed studio']);
    expect($order->fresh()->shipping_method_snapshot['pickup']['name'])->toBe('Test studio');
});

it('rejects disabled pickup inactive locations ineligible products and outdated pickup totals', function () {
    $user = User::factory()->create(); $this->actingAs($user);
    $offering = checkoutShippingOffering(); addCheckoutShippingLine($offering);
    $id = pickupTestLocation();
    $items = fn () => CartItem::where('user_id',$user->id)->get();
    $total = (int) $items()->sum('line_total_cents');
    $engine = app(CheckoutEngine::class);
    $attempt = fn ($amount) => $engine->prepareCartCheckout($user,$items(),null,null,$amount,$id);
    config(['shipping.pickup_enabled'=>false]);
    expect(fn () => $attempt($total))->toThrow(\Illuminate\Validation\ValidationException::class);
    config(['shipping.pickup_enabled'=>true]);
    expect(fn () => $attempt($total))->toThrow(\Illuminate\Validation\ValidationException::class);
    DB::table('assets')->where('id',$offering->asset_id)->update(['pickup_enabled'=>true]);
    DB::table('pickup_locations')->where('id',$id)->update(['is_active'=>false]);
    expect(fn () => $attempt($total))->toThrow(\Illuminate\Validation\ValidationException::class);
    DB::table('pickup_locations')->where('id',$id)->update(['is_active'=>true]);
    expect(fn () => $attempt($total+1))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(Order::where('user_id',$user->id)->count())->toBe(0);
});

it('requires payment and readiness before collection and preserves pickup fulfillment history', function () {
    config(['shipping.pickup_enabled'=>true]);
    $user = User::factory()->create(); $this->actingAs($user);
    $offering = checkoutShippingOffering();
    DB::table('assets')->where('id',$offering->asset_id)->update(['pickup_enabled'=>true]);
    addCheckoutShippingLine($offering);
    $items = CartItem::where('user_id',$user->id)->get();
    $engine = app(CheckoutEngine::class);
    $order = $engine->prepareCartCheckout($user,$items,null,null,(int)$items->sum('line_total_cents'),pickupTestLocation())->order;
    $service = app(\App\Services\OrderFulfillmentService::class);
    expect(fn () => $service->update($order,['fulfillment_status'=>'ready_for_pickup']))->toThrow(\Illuminate\Validation\ValidationException::class);
    $engine->markPaid($order);
    expect(fn () => $service->update($order,['fulfillment_status'=>'collected']))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn () => $service->update($order,['fulfillment_status'=>'shipped']))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service->update($order,['fulfillment_status'=>'ready_for_pickup']);
    $service->update($order,['fulfillment_status'=>'collected']);
    expect($order->fresh()->fulfillment_status->value)->toBe('collected')->and($order->fresh()->fulfilled_at)->not->toBeNull();
    expect($order->fulfillmentEvents()->pluck('status')->all())->toContain('ready_for_pickup','collected');
});
