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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],


    // Cloudflare Turnstile. Defaults are Cloudflare's public TEST keys (always pass):
    // set TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY to real keys for real protection.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY') ?: '1x00000000000000000000AA',
        'secret_key' => env('TURNSTILE_SECRET_KEY') ?: '1x0000000000000000000000000000000AA',
        // Cloudflare's test keys always pass and the widget prints "For testing
        // only. If seen, report to site owner" to every visitor, so the check is
        // only shown, and only required, once a real key is in the environment.
        'enabled' => (string) env('TURNSTILE_SITE_KEY', '') !== ''
            && ! str_starts_with((string) env('TURNSTILE_SITE_KEY', ''), '1x0000000'),
    ],


    // Calling: STUN finds a direct path, TURN relays when a direct one is
    // impossible (mobile networks, strict routers).
    //
    // TURN is deliberately empty by default. The old default pointed at
    // Metered's Open Relay, which is gone: the hostname now resolves to a
    // blackhole, so every call spent its ICE gathering time on a relay that
    // could never answer. Set TURN_URLS/TURN_USERNAME/TURN_CREDENTIAL to a live
    // provider (a free account anywhere) and relays start being offered again.
    'ice' => [
        'stun' => env('STUN_URLS', 'stun:stun.l.google.com:19302,stun:stun1.l.google.com:19302'),
        'turn_urls' => env('TURN_URLS', ''),
        'turn_username' => env('TURN_USERNAME', ''),
        'turn_credential' => env('TURN_CREDENTIAL', ''),
    ],

    // Firebase Cloud Messaging: the service account as base64 JSON, and the
    // project it belongs to. Empty means push is simply off.
    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'project_id' => env('FIREBASE_PROJECT_ID', 'wasal-app-9543c'),
        // The consent route: a client made in the same project, and where
        // Google sends the browser back to.
        'client_id' => env('GOOGLE_OAUTH_CLIENT_ID'),
        'client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET'),
        // No host baked in: an address in a default goes stale the moment the
        // site moves. Set GOOGLE_OAUTH_REDIRECT for the exact value Google has
        // registered, otherwise the app builds it from the current request.
        'redirect_uri' => env('GOOGLE_OAUTH_REDIRECT'),
    ],
];
