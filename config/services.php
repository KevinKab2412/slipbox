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

    /*
    | The MCP endpoint at /mcp/slipbox lets one agent act as one Slipbox user. The bearer token is a long
    | random secret; leaving it empty turns the endpoint off. The user must also be on LOGIN_ALLOWED_EMAILS
    | and have a verified email address.
    */
    'mcp' => [
        'bearer_token' => (string) env('MCP_BEARER_TOKEN', ''),
        'user_email' => (string) env('MCP_USER_EMAIL', ''),
    ],

    'yt_dlp' => [
        'path' => env('YT_DLP_PATH'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
