<?php

use App\Models\PushSubscription;

return [
    'vapid' => [
        'subject' => env('PUSH_VAPID_SUBJECT') ?: env('VAPID_SUBJECT', 'mailto:admin@example.com'),
        'public_key' => env('PUSH_VAPID_PUBLIC_KEY') ?: env('VAPID_PUBLIC_KEY'),
        'private_key' => env('PUSH_VAPID_PRIVATE_KEY') ?: env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],
    'model' => PushSubscription::class,
    'table_name' => env('WEBPUSH_DB_TABLE', 'push_subscriptions'),
    'database_connection' => env('WEBPUSH_DB_CONNECTION', env('DB_CONNECTION', 'mysql')),
    'client_options' => [
        'allow_redirects' => false,
        'connect_timeout' => (float) env('WEBPUSH_CONNECT_TIMEOUT', 5),
        'timeout' => (float) env('WEBPUSH_TIMEOUT', 15),
    ],
    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),
];
