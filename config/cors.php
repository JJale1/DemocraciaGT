<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [
        'http://100.110.85.35:8000',
        'http://127.0.0.1:8000',
        'http://localhost:8000',
        'http://192.168.*.*',
        'capacitor://localhost',
        'ionic://localhost',
    ],
    'allowed_origins_patterns' => [
        '^http://100\.\d+\.\d+\.\d+:\d+$',
        '^http://192\.168\.\d+\.\d+:\d+$',
        '^capacitor://localhost$',
        '^ionic://localhost$',
    ],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['*'],
    'max_age' => 0,
    'supports_credentials' => true,
];
