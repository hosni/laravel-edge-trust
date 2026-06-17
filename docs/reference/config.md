# Configuration Reference

Published file: `config/edge-trust.php`.

## `mode`

- **Type:** `string`
- **Default:** `hybrid`
- **Env:** `EDGE_TRUST_MODE`
- **Values:** `bundled` | `runtime` | `hybrid`

## `providers`

List of enabled provider keys. Empty list = all registered providers.

```php
'providers' => [
    'cloudflare',
    // 'aws_cloudfront',
    // 'fastly',
    // 'bunny',
    // 'google_cloud',
    // 'arvancloud',
],
```

Built-in keys: `cloudflare`, `aws_cloudfront`, `fastly`, `bunny`, `google_cloud`, `arvancloud`.

## `provider_sources`

Optional per-provider source override: `bundled` | `provider` | `registry` | `custom`.

## `provider_classes`

Map of built-in provider key ⇒ class name. Defaults to the package providers.

## `custom_providers`

```php
'custom_providers' => [
    // 'my-proxy' => \App\EdgeTrust\MyCustomProxyProvider::class,
],
```

You can also call `EdgeTrust::registerProvider()` at boot.

## `custom_ranges` / `exclude_ranges` / `custom_provider_ranges`

```php
'custom_ranges' => [
    // '203.0.113.0/24',
],

'exclude_ranges' => [
    // '198.51.100.0/24',
],

'custom_provider_ranges' => [
    // 'my-proxy' => ['203.0.113.10/32'],
],
```

## `cache`

| Key | Type | Env | Default | Description |
| --- | --- | --- | --- | --- |
| `store` | `?string` | `EDGE_TRUST_CACHE_STORE` | `null` | Cache store name; `null` uses the default |
| `prefix` | `string` | `EDGE_TRUST_CACHE_PREFIX` | `edge-trust` | Prefix for cache keys |
| `ttl` | `int` | `EDGE_TRUST_CACHE_TTL` | `86400` | Fresh cache lifetime (seconds) |
| `stale_ttl` | `int` | `EDGE_TRUST_CACHE_STALE_TTL` | `604800` | Last-known-good retention |
| `lock_seconds` | `int` | `EDGE_TRUST_SYNC_LOCK` | `120` | Sync lock duration |

## `http`

| Key | Type | Env | Default |
| --- | --- | --- | --- |
| `timeout` | `int` | `EDGE_TRUST_HTTP_TIMEOUT` | `30` |
| `connect_timeout` | `int` | `EDGE_TRUST_HTTP_CONNECT_TIMEOUT` | `10` |
| `user_agent` | `string` | `EDGE_TRUST_HTTP_USER_AGENT` | `hosni/laravel-edge-trust` |
| `reject_non_global` | `bool` | — | `true` |

## `registry`

Optional remote JSON catalog URL via `EDGE_TRUST_REGISTRY_URL`.

## `archives`

| Key | Default | Description |
| --- | --- | --- |
| `path` | `null` | Custom archives path; `null` uses package `resources/proxies` |
| `verify_checksums` | `true` | Verify archive digests |

## `validation`

| Key | Default | Description |
| --- | --- | --- |
| `reject_non_global` | `true` | Reject `0.0.0.0/0` and `::/0` |
| `reject_non_global_custom` | `false` | Apply the same rule to custom ranges |
| `min_prefixes_default` | `1` | Default minimum valid prefixes |
| `min_prefixes` | per-provider map | Provider-specific floors |
| `max_change_percent_default` | `50.0` | Max allowed swing vs previous set |
| `max_change_percent` | per-provider map | Overrides |

## `fallback`

| Key | Default | Description |
| --- | --- | --- |
| `use_last_known_good` | `true` | Prefer last successful sync on failure |
| `use_bundled` | `true` | Fall back to bundled archives |
| `fail_open_empty` | `false` | If true, empty resolution may trust nothing vs blocking |

## `headers`

Laravel `Request::HEADER_*` bitfield used by EdgeTrust's `TrustProxies` middleware.

## `logging`

| Key | Env | Default |
| --- | --- | --- |
| `enabled` | `EDGE_TRUST_LOGGING` | `true` |
| `channel` | `EDGE_TRUST_LOG_CHANNEL` | `null` |

## `sync`

| Key | Env | Default | Description |
| --- | --- | --- | --- |
| `schedule` | `EDGE_TRUST_SCHEDULE_SYNC` | `true` | Auto-register scheduled sync |
| `cron` | `EDGE_TRUST_SYNC_CRON` | `0 */6 * * *` | Cron expression |
| `force` | — | `false` | Bypass change-percent guards when scheduled |

## Example

```php
<?php

use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Illuminate\Http\Request;

return [
    'mode' => env('EDGE_TRUST_MODE', 'hybrid'),

    'providers' => [
        'cloudflare',
    ],

    'provider_classes' => [
        'cloudflare' => CloudflareProvider::class,
        // …
    ],

    'custom_providers' => [],
    'custom_ranges' => [],
    'exclude_ranges' => [],

    'cache' => [
        'store' => env('EDGE_TRUST_CACHE_STORE'),
        'prefix' => env('EDGE_TRUST_CACHE_PREFIX', 'edge-trust'),
        'ttl' => (int) env('EDGE_TRUST_CACHE_TTL', 86_400),
        'stale_ttl' => (int) env('EDGE_TRUST_CACHE_STALE_TTL', 604_800),
        'lock_seconds' => (int) env('EDGE_TRUST_SYNC_LOCK', 120),
    ],

    'validation' => [
        'reject_non_global' => true,
        'min_prefixes_default' => 1,
        'max_change_percent_default' => 50.0,
    ],

    'headers' => Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PREFIX
        | Request::HEADER_X_FORWARDED_AWS_ELB,

    'sync' => [
        'schedule' => env('EDGE_TRUST_SCHEDULE_SYNC', true),
        'cron' => env('EDGE_TRUST_SYNC_CRON', '0 */6 * * *'),
        'force' => false,
    ],
];
```
