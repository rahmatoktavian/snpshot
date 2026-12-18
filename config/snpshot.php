<?php

return [
    'storage_root' => env('PIPELINE_STORAGE_ROOT', storage_path('app/pipelines')),
    'java' => env('JAVA_BINARY', 'java'),
    'process_timeout' => (int) env('TOOL_TIMEOUT_SECONDS', 21600),
    'upload_max_kb' => (int) env('PIPELINE_UPLOAD_MAX_KB', 10485760),
    'admin_email' => env('SEED_ADMIN_EMAIL', 'researcher@snpshot.local'),
    'admin_password' => env('SEED_ADMIN_PASSWORD'),
];
