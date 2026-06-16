<?php

return [
    'drivers' => explode(',', env('PAYMENT_GATEWAYS', 'payos')),

    'payos' => [
        'client_id'    => env('PAYOS_CLIENT_ID'),
        'api_key'      => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'return_url'   => env('PAYOS_RETURN_URL', env('FRONTEND_URL').'/checkout/return'),
        'cancel_url'   => env('PAYOS_CANCEL_URL', env('FRONTEND_URL').'/checkout/cancel'),
    ],

    'stripe' => [
        'public_key'     => env('STRIPE_PUBLIC_KEY'),
        'secret_key'     => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency'       => env('STRIPE_CURRENCY', 'vnd'),
        // Max age (seconds) of a webhook's signed timestamp before it's rejected as a replay.
        'webhook_tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
    ],
];
