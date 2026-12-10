<?php

return [
    'api_version' => 'v1',

    'web_url' => env('MANGROSCAN_WEB_URL', 'http://localhost:5173'),

    'seed_user_password' => env('MANGROSCAN_SEED_USER_PASSWORD', ''),

    'features' => [
        'health_checks' => true,
        'request_ids' => true,
        'token_authentication' => true,
    ],

    'limits' => [
        'pagination_per_page_max' => 100,
    ],

    'auth' => [
        'refresh_token_ttl_days' => (int) env('AUTH_REFRESH_TOKEN_TTL_DAYS', 30),
        'access_token_ttl_minutes' => (int) env('AUTH_ACCESS_TOKEN_TTL_MINUTES', 60),
        'login_attempts_per_minute' => (int) env('AUTH_LOGIN_ATTEMPTS_PER_MINUTE', 5),
        'authenticated_requests_per_minute' => (int) env('AUTHENTICATED_REQUESTS_PER_MINUTE', 60),
    ],

    'ai_services' => [
        // Set in containers so database records containing localhost cannot
        // accidentally route inference back into the API container itself.
        'base_url' => env('AI_SERVICE_URL'),
        'connect_timeout_seconds' => (int) env('AI_SERVICE_CONNECT_TIMEOUT_SECONDS', 3),
        'timeout_seconds' => (int) env('AI_SERVICE_TIMEOUT_SECONDS', 10),
        'default_key' => env('AI_SERVICE_DEFAULT_KEY', '0310a5c58be36379f315b497959e1871e0a2af9ebf710aac5f5a0f2f1fa3d134'),
    ],

    'ai_processing' => [
        'conf_threshold' => (float) env('AI_CONF_THRESHOLD', 0.65),
        'retry_limit' => (int) env('PROCESSING_RETRY_LIMIT', 3),
        'tolerance' => (float) env('AI_CONFIDENCE_TOLERANCE', 0.05),
    ],

    'media' => [
        'disk' => env('MEDIA_UPLOAD_DISK', env('FILESYSTEM_DISK', 'local')),
        'upload_url_ttl_minutes' => (int) env('MEDIA_UPLOAD_URL_TTL_MINUTES', 30),
        'max_upload_bytes' => (int) env('MEDIA_MAX_UPLOAD_BYTES', 5_368_709_120),
        'max_image_upload_bytes' => (int) env('MEDIA_MAX_IMAGE_UPLOAD_BYTES', 16_777_216),
    ],

    'exports' => [
        'disk' => env('EXPORT_DISK', env('FILESYSTEM_DISK', 'local')),
        'download_url_ttl_minutes' => (int) env('EXPORT_DOWNLOAD_URL_TTL_MINUTES', 10),
    ],

    'spatial' => [
        'service_url' => env('SPATIAL_SERVICE_URL', env('AI_SERVICE_URL', 'http://127.0.0.1:8001')),
        'api_key' => env('SPATIAL_SERVICE_API_KEY', env('AI_SERVICE_DEFAULT_KEY', '0310a5c58be36379f315b497959e1871e0a2af9ebf710aac5f5a0f2f1fa3d134')),
        'connect_timeout_seconds' => (int) env('SPATIAL_SERVICE_CONNECT_TIMEOUT_SECONDS', 5),
        'timeout_seconds' => (int) env('SPATIAL_SERVICE_TIMEOUT_SECONDS', 1800),
        'poll_interval_ms' => (int) env('SPATIAL_POLL_INTERVAL_MS', 1500),
        'max_visualization_points' => (int) env('SPATIAL_VISUALIZATION_POINTS', 750_000),
        'auto_process_on_complete' => (bool) env('SPATIAL_AUTO_PROCESS_ON_COMPLETE', true),
    ],
];
