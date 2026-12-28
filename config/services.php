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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Polar Billing
    |--------------------------------------------------------------------------
    |
    | Supports Polar production and sandbox. Set POLAR_API_URL to
    | https://sandbox-api.polar.sh for sandbox. When the access token is blank,
    | local and testing environments use a demo subscription instead of checkout.
    |
    */

    'polar' => [
        'access_token' => env('POLAR_ACCESS_TOKEN'),
        'webhook_secret' => env('POLAR_WEBHOOK_SECRET'),
        'api_url' => env('POLAR_API_URL', 'https://api.polar.sh'),
        'currency' => env('POLAR_CURRENCY', 'usd'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Financial Copilot (OpenAI-compatible provider)
    |--------------------------------------------------------------------------
    |
    | The copilot works with any OpenAI-compatible chat completions API.
    | When no API key is configured, or the provider is unreachable, the
    | copilot falls back to verified local calculations.
    |
    */

    'ai' => [
        'endpoint' => env('AI_API_ENDPOINT', 'https://api.openai.com/v1'),
        'key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('AI_TIMEOUT', 20),
        'max_tokens' => (int) env('AI_MAX_TOKENS', 900),
        'temperature' => (float) env('AI_TEMPERATURE', 0.2),
        'daily_message_limit' => (int) env('AI_DAILY_LIMIT', 100),
    ],

];
