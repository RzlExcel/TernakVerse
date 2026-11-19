<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => (static function (): array {
        $isProduction = env('APP_ENV') === 'production';
        $appUrl = rtrim(trim((string) env('APP_URL', 'http://localhost')), '/');
        $extraOriginsRaw = (string) env('CORS_ALLOWED_ORIGINS', '');

        $origins = array_filter(
            array_merge(
                $appUrl !== '' ? [$appUrl] : [],
                array_map(
                    static fn (string $origin): string => rtrim(trim($origin), '/'),
                    explode(',', $extraOriginsRaw)
                )
            ),
            static fn (string $origin): bool => $origin !== '' && (! $isProduction || $origin !== '*')
        );

        return array_values(array_unique($origins));
    })(),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
