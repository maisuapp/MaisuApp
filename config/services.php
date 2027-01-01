<?php

return [
    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],
    'ses' => [
        'key' => env('SES_KEY'),
        'secret' => env('SES_SECRET'),
        'region' => env('SES_REGION', 'us-east-1'),
    ],
    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],
    'stripe' => [
        'model' => App\model\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook' => [
            'secret' => env('STRIPE_WEBHOOK_SECRET'),
            'tolerance' => env('STRIPE_WEBHOOK_TOLERANCE', 300),
        ],
    ],
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', 'http://localhost:8000/store-admin/login/facebook/callback'),
    ],
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'https://maisuapp.jp/provider-admin/auth/google/callback'),
    ],
    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],
    'firebase' => [
        'web' => [
            'apiKey' => env('FIREBASE_WEB_API_KEY'),
            'authDomain' => env('FIREBASE_WEB_AUTH_DOMAIN'),
            'databaseURL' => env('FIREBASE_WEB_DATABASE_URL'),
            'projectId' => env('FIREBASE_WEB_PROJECT_ID'),
            'storageBucket' => env('FIREBASE_WEB_STORAGE_BUCKET'),
            'messagingSenderId' => env('FIREBASE_WEB_MESSAGING_SENDER_ID'),
            'appId' => env('FIREBASE_WEB_APP_ID'),
            'measurementId' => env('FIREBASE_WEB_MEASUREMENT_ID'),
        ],
    ],
    'scraping_webhook' => [
        'secret' => env('SCRAPING_WEBHOOK_SECRET'),
    ],
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
    ],
    'google_translate' => [
        'key' => env('GOOGLE_TRANSLATE_KEY'),
    ],
    'gbizinfo' => [
        'api_token' => env('GBIZINFO_API_TOKEN'),
    ],
];
