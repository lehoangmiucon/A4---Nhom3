<?php

return [

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_CHAT_MODEL', 'gpt-5.4-mini'),
        'timeout' => (int) env('OPENAI_CHAT_TIMEOUT', 25),
        'max_output_tokens' => (int) env('OPENAI_CHAT_MAX_OUTPUT_TOKENS', 500),
        'monthly_budget_usd' => (float) env('OPENAI_CHAT_MONTHLY_BUDGET_USD', 7),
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

    'helpdesk_ai' => [
        'provider' => env('HELPDESK_AI_PROVIDER', 'openai'),
        'max_turns_per_session' => (int) env('HELPDESK_AI_MAX_TURNS_PER_SESSION', 40),
        'max_turns_per_minute' => (int) env('HELPDESK_AI_MAX_TURNS_PER_MINUTE', 12),
        'max_messages_per_session' => (int) env('HELPDESK_AI_MAX_MESSAGES_PER_SESSION', 200),
    ],

    'ollama' => [
        'url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen2.5:7b'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS_PATH'),
        'project_id' => env('FCM_PROJECT_ID'),
    ],

    'chat_assistant' => env('CHAT_ASSISTANT', 'gemini'),
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'voice_model' => env('GEMINI_VOICE_MODEL', 'gemini-live-1'),
        'voice_seconds' => (int) env('GEMINI_VOICE_SECONDS', 300),
        'model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
        'timeout' => env('GEMINI_CHAT_TIMEOUT', 25),
        'max_output_tokens' => env('GEMINI_CHAT_MAX_OUTPUT_TOKENS', 500),
    ],
    'emergency_ticket_review' => [
        'minutes' => env('EMERGENCY_TICKET_REVIEW_MINUTES', 15),
        'min_confidence' => env('EMERGENCY_TICKET_REVIEW_MIN_CONFIDENCE', 0.85),
        'auto_assign' => env('EMERGENCY_TICKET_AUTO_ASSIGN', true),
    ],

];
