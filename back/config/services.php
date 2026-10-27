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

    /*
    |--------------------------------------------------------------------------
    | API institucional (GeoPagos / SUCIVE)
    |--------------------------------------------------------------------------
    |
    | Solo lectura, HTTP Basic en cada solicitud. Las credenciales no se
    | versionan: se cargan en back/.env. Ver docs/modelado/api-institucional.md.
    |
    */

    'institucional' => [
        'documentos_ficticios' => (bool) env('INSTITUCIONAL_DOCUMENTOS_FICTICIOS', false),
        'base_url' => env('INSTITUCIONAL_BASE_URL', 'https://servicios.sanjose.gub.uy/utec_geopagos_service'),
        'usuario' => env('INSTITUCIONAL_USUARIO'),
        'password' => env('INSTITUCIONAL_PASSWORD'),
        'consultas_por_minuto' => max(1, (int) env('INSTITUCIONAL_CONSULTAS_POR_MINUTO', 30)),
    ],

];
