<?php

return [
    // Paid shipping takes precedence over the development-only preview.
    'pickup_enabled' => env('LOCAL_PICKUP_ENABLED', false),
    'enabled' => env('SHIPPING_ENABLED', false),
    'preview_enabled' => env('SHIPPING_PREVIEW_ENABLED', false),
];
