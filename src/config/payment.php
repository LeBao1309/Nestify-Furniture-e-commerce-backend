<?php

return [
    'drivers' => explode(',', env('PAYMENT_GATEWAYS', 'payos')),

    'payos' => [
        'client_id'    => env('PAYOS_CLIENT_ID'),
        'api_key'      => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'return_url'   => env('PAYOS_RETURN_URL', env('FRONTEND_URL').'/checkout/return'),
        'cancel_url'   => env('PAYOS_CANCEL_URL', env('FRONTEND_URL').'/checkout/cancel'),
        'webhook_url'  => env('PAYOS_WEBHOOK_URL', rtrim((string) env('APP_URL'), '/').'/api/webhooks/payment/payos'),
    ],
];
