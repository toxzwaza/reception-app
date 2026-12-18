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

    // AkiTalk Bridge 経由のTeams通知（社内Notifyバッチ notify.py と同一の送信経路）
    // 旧 Office365 Incoming Webhook が Microsoft 廃止により送信不可となったため移行。
    'akitalk_bridge' => [
        'url' => env('AKITALK_BRIDGE_URL', 'https://akitalk.akioka-sub.com/api/teams/bridge-notify'),
        'api_key' => env('AKITALK_BRIDGE_API_KEY'),
        'sender' => env('AKITALK_BRIDGE_SENDER', 'AK受付システム通知'),
        // Teams カードの見出し（アイコン＋システム名の色の帯）。空にすると送らない（従来表示）
        'system' => env('AKITALK_BRIDGE_SYSTEM', '受付システム'),
        'icon' => env('AKITALK_BRIDGE_ICON', '🏢'),
        'color' => env('AKITALK_BRIDGE_COLOR', 'good'),
    ],

    // 名刺の AI OCR（Gemini API）。鍵はサーバーの環境変数だけで持ち、画面には渡さない。
    // 鍵が空なら OCR は使わず、受付は手入力で進む。
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'ocr_model' => env('GEMINI_OCR_MODEL', 'gemini-3.5-flash-lite'),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        'ocr_timeout' => (int) env('GEMINI_OCR_TIMEOUT', 10), // 秒
        'ocr_per_minute' => (int) env('GEMINI_OCR_PER_MINUTE', 10),
        'ocr_per_day' => (int) env('GEMINI_OCR_PER_DAY', 300),
    ],

    'teams' => [
        'webhook_url' => env('TEAMS_WEBHOOK_URL'),
        'default_webhook_url' => env('TEAMS_DEFAULT_WEBHOOK_URL'),
        'interview_webhook_url' => env('TEAMS_INTERVIEW_WEBHOOK_URL'),
        'departments' => [
            1 => env('TEAMS_DEPT_SALES_WEBHOOK_URL'),      // 営業部
            2 => env('TEAMS_DEPT_GENERAL_WEBHOOK_URL'),    // 総務部
            3 => env('TEAMS_DEPT_ACCOUNTING_WEBHOOK_URL'), // 経理部
            4 => env('TEAMS_DEPT_HR_WEBHOOK_URL'),         // 人事部
            5 => env('TEAMS_DEPT_DEV_WEBHOOK_URL'),        // 開発部
            6 => env('TEAMS_DEPT_MARKETING_WEBHOOK_URL'),  // マーケティング部
        ],
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'phone_number' => env('TWILIO_PHONE_NUMBER'),
        'api_key' => env('TWILIO_API_KEY'),
        'api_secret' => env('TWILIO_API_SECRET'),
        'twiml_app_sid' => env('TWILIO_TWIML_APP_SID'),
    ],

    // 事務所ディスプレイ表示システム（52インチダッシュボード）用の表示専用APIトークン
    'display' => [
        'token' => env('DISPLAY_API_TOKEN'),
    ],

    'microsoft_graph' => [
        'tenant_id' => env('GRAPH_TENANT_ID'),
        'client_id' => env('GRAPH_CLIENT_ID'),
        'client_secret' => env('GRAPH_CLIENT_SECRET'),
    ],

];
