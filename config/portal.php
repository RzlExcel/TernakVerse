<?php

declare(strict_types=1);

return [
    'opaque_prefix' => trim((string) env('PORTAL_OPAQUE_PREFIX', 'p/tv-8f4a2c'), '/'),
    'staff_subdomain' => env('PORTAL_STAFF_SUBDOMAIN', null),
    'hide_legacy_paths' => filter_var(
        env('PORTAL_HIDE_LEGACY_PATHS', env('APP_ENV') === 'production'),
        FILTER_VALIDATE_BOOLEAN
    ),
];
