<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    // PAYMENT_DRIVER=stripe. Both values only in .env, never in git.
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),                  // sk_test_... from the Stripe dashboard
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),  // whsec_... from the Stripe CLI (local) or the dashboard
    ],

    'n8n' => [
        // Base URL Laravel posts domain-event webhooks to (order.paid, ticket.created, ...).
        'webhook_url' => env('N8N_WEBHOOK_URL', 'http://n8n:5678/webhook'),
        // Shared secret sent with those webhooks in the X-Loopcast-Token header; `ddev n8n-setup` puts the same value in n8n's credential store.
        'webhook_secret' => env('N8N_WEBHOOK_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
