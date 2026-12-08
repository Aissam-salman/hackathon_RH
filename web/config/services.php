<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Screenshots of imported Word forms, sent to the LLM and shown during review.
    // LibreOffice is started on demand (nothing stays in memory); disable on very small servers.
    'word_screenshots' => [
        'enabled' => (bool) env('WORD_SCREENSHOTS', true),
        'binary' => env('SOFFICE_BINARY', 'soffice'),
    ],

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL'),
        // Optional size-based routing: forms of at least `large_from_chars` characters go to
        // `model_large` (0 or no model = always `model`). See `php artisan llm:benchmark`.
        'model_large' => env('OPENROUTER_MODEL_LARGE'),
        'large_from_chars' => (int) env('OPENROUTER_LARGE_FROM_CHARS', 0),
        // Optional second chance when a model fails (invalid JSON, provider error).
        'fallback' => env('OPENROUTER_MODEL_FALLBACK'),
        'reasoning' => env('OPENROUTER_REASONING', 'low'),
        // Imports + re-analyses allowed per user and per hour (each one is a paid LLM call).
        'per_hour' => (int) env('OPENROUTER_IMPORTS_PER_HOUR', 30),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
    ],

];
