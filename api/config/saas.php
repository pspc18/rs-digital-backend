<?php

return [
    'otp' => [
        // Fixed dev OTP (1234) is ONLY allowed when APP_ENV === 'local' AND OTP_DEV_FIXED_ENABLED=true.
        'dev_fixed_enabled' => filter_var(env('OTP_DEV_FIXED_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'dev_fixed_code' => (string) env('OTP_DEV_FIXED_CODE', '1234'),
        'expiry_minutes' => (int) env('OTP_EXPIRY_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'rate_limit_per_minute' => (int) env('OTP_RATE_LIMIT_PER_MINUTE', 3),
    ],

    'ai' => [
        'service_url' => rtrim((string) env('AI_SERVICE_URL', 'http://127.0.0.1:8001'), '/'),
        'internal_secret' => (string) env('AI_INTERNAL_SECRET', 'change_me_hmac_shared_secret_32chars_min'),
        'callback_url' => (string) env('AI_CALLBACK_URL', 'http://127.0.0.1:8000/api/v1/internal/ai/callback'),
        'timeout_seconds' => (int) env('AI_REQUEST_TIMEOUT_SECONDS', 30),
    ],

    'media' => [
        'signed_url_ttl_minutes' => (int) env('MEDIA_SIGNED_URL_TTL_MINUTES', 30),
    ],

    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'redirect_uri' => env('META_REDIRECT_URI'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'graph_version' => env('META_GRAPH_API_VERSION', 'v21.0'),
    ],
];
