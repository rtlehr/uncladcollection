<?php

namespace App\Services;

use Stripe\StripeClient;

class InventoryPaymentGateway
{
    public function retrieve(string $id): object
    {
        return (new StripeClient(config('stripe.secret')))->checkout->sessions->retrieve($id, []);
    }

    public function expire(string $id): object
    {
        return (new StripeClient(config('stripe.secret')))->checkout->sessions->expire($id, []);
    }
}
