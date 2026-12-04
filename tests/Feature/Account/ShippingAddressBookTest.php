<?php

use App\Models\CustomerShippingAddress;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function shippingBookPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'nickname' => 'Home', 'is_default' => false,
        'address' => ['full_name' => 'Test Customer', 'address_line_1' => '100 Example Road', 'city' => 'Winchester', 'region' => 'VA', 'postal_code' => '22601', 'country_code' => 'US'],
    ], $overrides);
}

it('creates a first default address and switches defaults without affecting other customers', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('account.addresses.store'), shippingBookPayload())->assertRedirect();
    $first = CustomerShippingAddress::where('user_id', $user->id)->firstOrFail();
    expect($first->is_default)->toBeTrue();
    $this->post(route('account.addresses.store'), shippingBookPayload(['nickname' => 'Work']))->assertRedirect();
    $second = CustomerShippingAddress::where('user_id', $user->id)->where('nickname', 'Work')->firstOrFail();
    expect($second->is_default)->toBeFalse();
    $this->patch(route('account.addresses.default', $second->id))->assertRedirect();
    expect($first->fresh()->is_default)->toBeFalse()->and($second->fresh()->is_default)->toBeTrue();
    $this->put(route('account.addresses.update', $second->id), shippingBookPayload(['nickname' => 'Office']))->assertRedirect();
    expect($second->fresh()->nickname)->toBe('Office')->and($second->fresh()->is_default)->toBeTrue();
    $this->delete(route('account.addresses.destroy', $second->id))->assertRedirect();
    expect($first->fresh()->is_default)->toBeTrue();
    $this->assertDatabaseMissing('customer_shipping_addresses', ['id' => $second->id]);
});

it('restricts saved address visibility and mutations to the owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($owner)->post(route('account.addresses.store'), shippingBookPayload())->assertRedirect();
    $address = CustomerShippingAddress::where('user_id', $owner->id)->firstOrFail();
    $this->actingAs($other)->get(route('account.addresses.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Account/Addresses/Index')->has('addresses', 0));
    $this->put(route('account.addresses.update', $address->id), shippingBookPayload())->assertNotFound();
    $this->patch(route('account.addresses.default', $address->id))->assertNotFound();
    $this->delete(route('account.addresses.destroy', $address->id))->assertNotFound();
    $this->assertDatabaseHas('customer_shipping_addresses', ['id' => $address->id, 'user_id' => $owner->id]);
});

it('requires complete domestic addresses and ignores supplied owner identifiers', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user)->post(route('account.addresses.store'), shippingBookPayload(['address' => ['city' => '', 'country_code' => 'CA']]))->assertSessionHasErrors(['address.city', 'address.country_code']);
    $this->post(route('account.addresses.store'), shippingBookPayload(['user_id' => $other->id]))->assertRedirect();
    $this->assertDatabaseHas('customer_shipping_addresses', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('customer_shipping_addresses', ['user_id' => $other->id]);
});

it('requires authentication to access the address book', function () {
    $this->get(route('account.addresses.index'))->assertRedirect(route('login'));
    $this->post(route('account.addresses.store'), shippingBookPayload())->assertRedirect(route('login'));
});
