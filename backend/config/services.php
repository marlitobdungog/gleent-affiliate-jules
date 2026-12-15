<?php

return [

    'affiliate' => [
        'short_links_enabled' => env('AFFILIATE_SHORT_LINKS_ENABLED', true),
        'short_link_base_url' => env('AFFILIATE_SHORT_LINK_BASE_URL', env('APP_URL', 'http://localhost')),
        'click_token_ttl_minutes' => env('AFFILIATE_CLICK_TOKEN_TTL_MINUTES', 10),
        'lead_capture_token' => env('AFFILIATE_LEAD_CAPTURE_TOKEN'),
        'crm_stage_sync_token' => env('AFFILIATE_CRM_STAGE_SYNC_TOKEN'),
        'analytics_timezone' => env('AFFILIATE_ANALYTICS_TIMEZONE', 'Asia/Manila'),
        'analytics_visitor_cookie_days' => 400,
        'analytics_visitor_cookie_name' => 'gleent_visitor',
        'short_code_length' => 8,
        'short_code_alphabet' => 'abcdefghjkmnpqrstuvwxyz23456789',
    ],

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
];
