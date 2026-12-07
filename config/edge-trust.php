<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Providers\ArvanCloudProvider;
use Hosni\EdgeTrust\Providers\AwsCloudFrontProvider;
use Hosni\EdgeTrust\Providers\BunnyProvider;
use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Hosni\EdgeTrust\Providers\FastlyProvider;
use Hosni\EdgeTrust\Providers\GoogleCloudProvider;
use Illuminate\Http\Request;

$edgeTrustCsv = static function (mixed $value): array {
    if ($value === null || $value === '') {
        return [];
    }

    return array_values(array_filter(array_map(
        static fn (string $item): string => trim($item),
        explode(',', (string) $value),
    )));
};

$providers = env('EDGE_TRUST_PROVIDERS', '*');

return [

    /*
    |--------------------------------------------------------------------------
    | Resolution Mode
    |--------------------------------------------------------------------------
    |
    | bundled  – package archives only (no HTTP)
    | runtime  – fetch via providers into cache (never on every request)
    | hybrid   – valid runtime cache → last known good → bundled (recommended)
    |
    */

    'mode' => env('EDGE_TRUST_MODE', 'hybrid'),

    /*
    |--------------------------------------------------------------------------
    | Enabled Providers
    |--------------------------------------------------------------------------
    |
    | Comma-separated keys via EDGE_TRUST_PROVIDERS (no config publish needed).
    | Default: cloudflare. Empty string or * enables every registered provider.
    |
    | Example: EDGE_TRUST_PROVIDERS=cloudflare,aws_cloudfront,fastly,arvancloud
    |
    */

    'providers' => ($providers === '*' || $providers === null)
        ? []
        : $edgeTrustCsv($providers),

    /*
    |--------------------------------------------------------------------------
    | Per-provider Source Override
    |--------------------------------------------------------------------------
    |
    | bundled | provider | registry | custom
    |
    */

    'provider_sources' => [
        // 'cloudflare' => 'provider',
    ],

    /*
    |--------------------------------------------------------------------------
    | Built-in Provider Classes
    |--------------------------------------------------------------------------
    */

    'provider_classes' => [
        'cloudflare' => CloudflareProvider::class,
        'aws_cloudfront' => AwsCloudFrontProvider::class,
        'fastly' => FastlyProvider::class,
        'bunny' => BunnyProvider::class,
        'google_cloud' => GoogleCloudProvider::class,
        'arvancloud' => ArvanCloudProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Providers
    |--------------------------------------------------------------------------
    |
    | Register additional providers here or via EdgeTrust::registerProvider().
    |
    */

    'custom_providers' => [
        // 'my-proxy' => \App\EdgeTrust\MyCustomProxyProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom / Exclude Ranges
    |--------------------------------------------------------------------------
    |
    | Comma-separated CIDRs via EDGE_TRUST_CUSTOM_RANGES / EDGE_TRUST_EXCLUDE_RANGES.
    |
    | Example (CDN + lab): EDGE_TRUST_CUSTOM_RANGES=203.0.113.0/24
    | Example (nginx in Docker/Compose — typical 172.16/12 nets):
    |   EDGE_TRUST_CUSTOM_RANGES=172.16.0.0/12
    | Prefer pinning known nets when possible, e.g. 172.17.0.0/16,172.21.0.0/16.
    |
    */

    'custom_ranges' => $edgeTrustCsv(env('EDGE_TRUST_CUSTOM_RANGES')),

    'exclude_ranges' => $edgeTrustCsv(env('EDGE_TRUST_EXCLUDE_RANGES')),

    'custom_provider_ranges' => [
        // 'my-proxy' => ['203.0.113.10/32'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */

    'cache' => [
        'store' => env('EDGE_TRUST_CACHE_STORE') ?: null, // null = default
        'prefix' => env('EDGE_TRUST_CACHE_PREFIX', 'edge-trust'),
        'ttl' => (int) env('EDGE_TRUST_CACHE_TTL', 60 * 60 * 24), // 24h
        'stale_ttl' => (int) env('EDGE_TRUST_CACHE_STALE_TTL', 60 * 60 * 24 * 7), // 7d
        'lock_seconds' => (int) env('EDGE_TRUST_SYNC_LOCK', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client
    |--------------------------------------------------------------------------
    */

    'http' => [
        'timeout' => (int) env('EDGE_TRUST_HTTP_TIMEOUT', 30),
        'connect_timeout' => (int) env('EDGE_TRUST_HTTP_CONNECT_TIMEOUT', 10),
        'user_agent' => env('EDGE_TRUST_HTTP_USER_AGENT', 'hosni/laravel-edge-trust'),
        'reject_non_global' => filter_var(env('EDGE_TRUST_REJECT_NON_GLOBAL', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Registry (optional remote JSON catalog)
    |--------------------------------------------------------------------------
    */

    'registry' => [
        'url' => env('EDGE_TRUST_REGISTRY_URL') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Archives
    |--------------------------------------------------------------------------
    */

    'archives' => [
        'path' => env('EDGE_TRUST_ARCHIVES_PATH') ?: null, // null = package resources/proxies
        'verify_checksums' => filter_var(env('EDGE_TRUST_VERIFY_CHECKSUMS', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation & Sanity Checks
    |--------------------------------------------------------------------------
    */

    'validation' => [
        'reject_non_global' => filter_var(env('EDGE_TRUST_REJECT_NON_GLOBAL', true), FILTER_VALIDATE_BOOLEAN),
        'reject_non_global_custom' => filter_var(env('EDGE_TRUST_REJECT_NON_GLOBAL_CUSTOM', false), FILTER_VALIDATE_BOOLEAN),
        'min_prefixes_default' => 1,
        'min_prefixes' => [
            'cloudflare' => 5,
            'aws_cloudfront' => 10,
            'fastly' => 3,
            'bunny' => 10,
            'google_cloud' => 10,
            'arvancloud' => 1,
        ],
        'max_change_percent_default' => 50.0,
        'max_change_percent' => [
            // 'cloudflare' => 40.0,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback Behaviour
    |--------------------------------------------------------------------------
    */

    'fallback' => [
        'use_last_known_good' => filter_var(env('EDGE_TRUST_USE_LAST_KNOWN_GOOD', true), FILTER_VALIDATE_BOOLEAN),
        'use_bundled' => filter_var(env('EDGE_TRUST_USE_BUNDLED', true), FILTER_VALIDATE_BOOLEAN),
        'fail_open_empty' => filter_var(env('EDGE_TRUST_FAIL_OPEN_EMPTY', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted Headers (Laravel Request::HEADER_* bitfield)
    |--------------------------------------------------------------------------
    */

    'headers' => Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PREFIX
        | Request::HEADER_X_FORWARDED_AWS_ELB,

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */

    'logging' => [
        'enabled' => filter_var(env('EDGE_TRUST_LOGGING', true), FILTER_VALIDATE_BOOLEAN),
        'channel' => env('EDGE_TRUST_LOG_CHANNEL') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled Sync
    |--------------------------------------------------------------------------
    |
    | When schedule is true, the service provider registers edge-trust:sync
    | on the given cron expression (requires scheduler).
    |
    */

    'sync' => [
        'schedule' => filter_var(env('EDGE_TRUST_SCHEDULE_SYNC', true), FILTER_VALIDATE_BOOLEAN),
        'cron' => env('EDGE_TRUST_SYNC_CRON', '0 */6 * * *'),
        'force' => filter_var(env('EDGE_TRUST_SYNC_FORCE', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
