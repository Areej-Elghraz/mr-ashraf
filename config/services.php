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

    /*
    | Firebase Cloud Messaging (HTTP v1, topic messages) for notification pushes. Disabled
    | unless FCM_ENABLED=true. `credentials` is the PATH of the service-account JSON file,
    | kept outside the repository and the web root; its content is never logged or exposed.
    | Push policy (age, attempts, allowed topics …): config/mr_ashraf.php `push`.
    */
    'fcm' => [
        'enabled' => (bool) env('FCM_ENABLED', false),
        'project_id' => env('FCM_PROJECT_ID'),
        'topic' => env('FCM_TOPIC'),
        'credentials' => env('FCM_CREDENTIALS_PATH'),
        'connect_timeout' => (float) env('FCM_CONNECT_TIMEOUT', 3),
        'timeout' => (float) env('FCM_TIMEOUT', 10),
    ],

    /*
    | Cloudflare Browser Run (REST `/pdf`) for supplier catalog PDFs. The token is an API token
    | with the Browser Run permission only; it is never logged. Catalog policy (timeouts, pacing,
    | budget): config/mr_ashraf.php `catalog.renderer`.
    */
    'cloudflare_browser_run' => [
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'token' => env('CLOUDFLARE_BROWSER_RUN_TOKEN'),
    ],

];
