<?php

return [
    'reconcile_inventory' => env('STRIPE_RECONCILE_INVENTORY', false),
    'key' => env('STRIPE_KEY'),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
];