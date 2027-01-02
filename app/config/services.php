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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WAHA WhatsApp API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for WAHA (WhatsApp HTTP API) for sending messages directly
    | from the Dashboard without going through n8n.
    |
    */
    'waha' => [
        'url' => env('WAHA_API_URL'),
        'api_key' => env('WAHA_API_KEY'),
        'session' => env('WAHA_SESSION', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | n8n Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for n8n webhooks for WhatsApp integration.
    |
    */
    'n8n' => [
        'reply_webhook_url' => env('N8N_REPLY_WEBHOOK_URL'),
        'url' => env('N8N_URL', 'http://localhost:5678'),
        'api_key' => env('N8N_API_KEY', ''),
    ],

    'gowa' => [
        'url' => env('GOWA_API_URL', 'http://gowa:3000'),
        'basic_auth' => env('GOWA_BASIC_AUTH'),
        'webhook_secret' => env('GOWA_WEBHOOK_SECRET'),
        'outbound_rate_per_minute' => (int) env('GOWA_OUTBOUND_RATE_LIMIT', 45),
    ],

    'telegram_security' => [
        'bot_token' => env('TELEGRAM_SECURITY_BOT_TOKEN'),
        'chat_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('TELEGRAM_SECURITY_CHAT_ID', ''))))),
        'allowed_chat_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('TELEGRAM_SECURITY_ALLOWED_CHAT_IDS', ''))))),
        'webhook_secret' => env('TELEGRAM_SECURITY_WEBHOOK_SECRET'),
    ],

    'vps' => [
        'public_ip' => env('VPS_PUBLIC_IP', '43.173.6.29'),
    ],

    'forensic' => [
        'url' => env('FORENSIC_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('FORENSIC_API_TOKEN'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_API_BASE_URL'),
    ],

    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
    ],

    'tiktok' => [
        'client_key' => env('TIKTOK_CLIENT_KEY', ''),
        'client_secret' => env('TIKTOK_CLIENT_SECRET', ''),
    ],

    'app_defaults' => [
        'kecamatan_name' => env('KECAMATAN_NAME', 'Kecamatan'),
        'public_base_url' => env('PUBLIC_BASE_URL'),
        'gov_website_url' => env('GOV_WEBSITE_URL', ''),
    ],

    'siskaperbapo' => [
        'base_url' => env('SISKAPERBAPO_BASE_URL', 'https://siskaperbapo.jatimprov.go.id'),
        'default_kabkota' => env('SISKAPERBAPO_KABKOTA', 'probolinggokab'),
        'default_area_name' => env('SISKAPERBAPO_AREA_NAME', 'Kabupaten Probolinggo'),
        'default_market_code' => env('SISKAPERBAPO_MARKET_CODE', '85'),
        'default_market_name' => env('SISKAPERBAPO_MARKET_NAME', 'Pasar Semampir (Kraksaan)'),
        'secondary_market_code' => env('SISKAPERBAPO_SECONDARY_MARKET_CODE', '83'),
        'secondary_market_name' => env('SISKAPERBAPO_SECONDARY_MARKET_NAME', 'Pasar Dringu'),
        'timeout' => (int) env('SISKAPERBAPO_TIMEOUT', 12),
    ],

    'bapanas' => [
        'base_url' => env('BAPANAS_API_BASE_URL', 'https://api-panelhargav2.badanpangan.go.id'),
        'default_province_id' => (int) env('BAPANAS_PROVINCE_ID', 15),
        'default_province_name' => env('BAPANAS_PROVINCE_NAME', 'Jawa Timur'),
        'default_city_id' => (int) env('BAPANAS_CITY_ID', 238),
        'default_city_name' => env('BAPANAS_CITY_NAME', 'Kabupaten Probolinggo'),
        'level_harga_id' => (int) env('BAPANAS_LEVEL_HARGA_ID', 3),
        'timeout' => (int) env('BAPANAS_TIMEOUT', 12),
        // 'bapanas' (default reliable JSON on VPS), 'siskaperbapo' (with Bapanas fallback on 403), or 'auto'
        'source_mode' => env('SEMBAKO_SOURCE_MODE', 'bapanas'),
    ],

    /*
    |--------------------------------------------------------------------------
    | API Security Configuration
    |--------------------------------------------------------------------------
    */
    'api_tokens' => [
        'whatsapp' => env('WHATSAPP_API_TOKEN'),
        'dashboard' => env('DASHBOARD_API_TOKEN'),
        // Set ALLOW_LEGACY_API_TOKENS=true sementara hanya jika masih ada integrasi yang belum memakai ApiToken ter-hash di database.
        'allow_legacy' => (bool) env('ALLOW_LEGACY_API_TOKENS', false),
    ],

];
