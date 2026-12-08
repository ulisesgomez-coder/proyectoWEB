<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4201'),
    'google_enabled' => env('GOOGLE_ENABLED', false),
    'recaptcha_enabled' => env('RECAPTCHA_ENABLED', false),
    'recaptcha_secret' => env('RECAPTCHA_SECRET'),
    'recaptcha_hosts' => array_filter(explode(',', env('RECAPTCHA_HOSTS', 'localhost,127.0.0.1'))),
    'cloudinary' => [
        'cloud' => env('CLOUDINARY_CLOUD_NAME'),
        'key' => env('CLOUDINARY_API_KEY'),
        'secret' => env('CLOUDINARY_API_SECRET'),
    ],
    'stripe_enabled' => env('STRIPE_ENABLED', false),
    'stripe_secret' => env('STRIPE_SECRET'),
    'stripe_webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
];
