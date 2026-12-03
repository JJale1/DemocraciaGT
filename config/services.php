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
    | Servidor MCP de datosmcp: perfiles oficiales de partidos políticos de
    | Guatemala (herramienta `party_profile`) para `php artisan sync:party-profiles`.
    | La clave se crea en https://datosmcp.com/account (agentes: POST
    | https://api.datosmcp.com/api/v1/agent/signup). Sin clave se puede usar
    | `--file=` para sincronizar desde un JSON exportado.
    */
    'datosmcp' => [
        'url' => env('DATOSMCP_URL', 'https://mcp.datosmcp.com/mcp'),
        'key' => env('DATOSMCP_API_KEY'),
        'tool' => env('DATOSMCP_TOOL', 'party_profile'),
    ],

];
