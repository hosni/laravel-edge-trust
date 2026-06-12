<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Providers\ArvanCloudProvider;
use Hosni\EdgeTrust\Providers\AwsCloudFrontProvider;
use Hosni\EdgeTrust\Providers\BunnyProvider;
use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Hosni\EdgeTrust\Providers\FastlyProvider;
use Hosni\EdgeTrust\Providers\GoogleCloudProvider;
use Illuminate\Http\Request;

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
    | Leave empty to enable all registered providers. Otherwise list keys.
    |
    */

    'providers' => [
        'cloudflare',
        // 'aws_cloudfront',
        // 'fastly',
        // 'bunny',
        // 'google_cloud',
        // 'arvancloud',
    ],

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
    */

    'custom_ranges' => [
        // '203.0.113.0/24',
    ],

    'exclude_ranges' => [
        // '198.51.100.0/24',
    ],

    'custom_provider_ranges' => [
        // 'my-proxy' => ['203.0.113.10/32'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */

    'cache' => [
        'store' => env('EDGE_TRUST_CACHE_STORE', null), // null = default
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
        'reject_non_global' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Registry (optional remote JSON catalog)
    |--------------------------------------------------------------------------
    */

    'registry' => [
        'url' => env('EDGE_TRUST_REGISTRY_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Archives
    |--------------------------------------------------------------------------
    */

    'archives' => [
        'path' => null, // null = package resources/proxies
        'verify_checksums' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation & Sanity Checks
    |--------------------------------------------------------------------------
    */

    'validation' => [
        'reject_non_global' => true,
        'reject_non_global_custom' => false,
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
        'use_last_known_good' => true,
        'use_bundled' => true,
        'fail_open_empty' => false,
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
        'enabled' => env('EDGE_TRUST_LOGGING', true),
        'channel' => env('EDGE_TRUST_LOG_CHANNEL', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled Sync
    |--------------------------------------------------------------------------
    |
    | When schedule_sync is true, the service provider registers
    | edge-trust:sync on the given cron expression (requires scheduler).
    |
    */

    'sync' => [
        'schedule' => env('EDGE_TRUST_SCHEDULE_SYNC', true),
        'cron' => env('EDGE_TRUST_SYNC_CRON', '0 */6 * * *'),
        'force' => false,
    ],

];
