<?php
return [
    'customers' => env('CUSTOMER_AI_ENABLED', false),
    'support' => env('CUSTOMER_AI_SUPPORT', false),
    'guests' => env('CUSTOMER_AI_GUESTS', false),
    'hourly' => (int) env('CUSTOMER_AI_HOURLY', 6),
    'daily' => (int) env('CUSTOMER_AI_DAILY', 20),
    'installation_daily' => (int) env('CUSTOMER_AI_INSTALLATION_DAILY', 100),
];
