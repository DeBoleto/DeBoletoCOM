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

    'ultramsg' => [
        'instance' => env('ULTRAMSG_INSTANCE'),
        'token' => env('ULTRAMSG_TOKEN'),
        'base_url' => env('ULTRAMSG_BASE_URL', 'https://api.ultramsg.com'),
        'ticket_image' => env('ULTRAMSG_TICKET_IMAGE', rtrim(env('DEBOLETO_URL', 'https://deboleto.net'), '/').'/images/boletodigital.jpg'),
        'bond_image' => env('ULTRAMSG_BOND_IMAGE', rtrim(env('DEBOLETO_URL', 'https://deboleto.net'), '/').'/images/bonos/bonos2026.jpg'),
        'country_code' => env('ULTRAMSG_COUNTRY_CODE', '+52'),
    ],

    'stytch' => [
        'project_id' => env('STYTCH_PROJECT_ID'),
        'secret' => env('STYTCH_SECRET'),
        'base_url' => env('STYTCH_BASE_URL', 'https://api.stytch.com/v1'),
        'code_minutes' => 5,
    ],

    'openpay' => [
        'merchant_id' => env('OPENPAY_MERCHANT_ID'),
        'private_key' => env('OPENPAY_PRIVATE_KEY'),
        'public_key' => env('OPENPAY_PUBLIC_KEY'),
        'production' => (bool) env('OPENPAY_PRODUCTION', false),
        'webhook_user' => env('OPENPAY_WEBHOOK_USER'),
        'webhook_password' => env('OPENPAY_WEBHOOK_PASSWORD'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'base_url' => 'https://api.stripe.com',
        'timeout' => (int) env('STRIPE_TIMEOUT', 20),
        // Versión fija de la API: la primera con wallet_options (para ocultar Link) y que aún
        // acepta payment_method_types (Stripe lo quita en 2026-09-30.endive).
        'api_version' => env('STRIPE_API_VERSION', '2025-04-30.basil'),
    ],

    'facebook' => [
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v26.0'),
    ],

    'ligamx' => [
        'url' => env('LIGA_MX_URL'),
        'contact_list' => env('LIGA_ID'),
    ],

    // Firma de las ligas de reportes que descarga el organizador (mismo valor en los dos).
    'organizer' => [
        'reports_secret' => env('ORGANIZER_REPORTS_SECRET'),
    ],

    // Firma de la vista previa de mapas que abre deboletoadmin (mismo valor en los dos).
    'map_preview' => [
        'secret' => env('MAP_PREVIEW_SECRET'),
    ],

    // Editor de ubicación del evento: Photon para buscar y Nominatim para la dirección de un punto.
    'geocoder' => [
        'search_url' => env('GEOCODER_SEARCH_URL') ?: 'https://photon.komoot.io/api/',
        'reverse_url' => env('GEOCODER_REVERSE_URL') ?: 'https://nominatim.openstreetmap.org/reverse',
        'user_agent' => env('GEOCODER_USER_AGENT') ?: 'event-location-picker/1.0',
    ],

];
