# Configuration

After publishing, EdgeTrust is configured in `config/edge-trust.php`.

## Mode

```php
'mode' => env('EDGE_TRUST_MODE', 'hybrid'),
```

| Mode | Description |
| --- | --- |
| `bundled` | Use only shipped archives. No outbound HTTP for IP lists at request time. |
| `runtime` | Fetch from provider sources when resolving ranges (subject to cache TTLs). |
| `hybrid` | Prefer fresh runtime data; fall back to last-known-good, then bundled archives. |

See [Modes](/concepts/modes) for trade-offs.

## Providers

List the provider keys you want enabled. An empty array enables all registered providers:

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

Only enable providers that sit in front of your origin. Trusting unused ranges widens the set of IPs Laravel will treat as proxies.

Override a provider's resolution source when needed:

```php
'provider_sources' => [
    // 'cloudflare' => 'provider', // bundled | provider | registry | custom
],
```

## Custom ranges

```php
'custom_ranges' => [
    // '203.0.113.0/24',
],

'exclude_ranges' => [
    // '198.51.100.0/24',
],
```

See [Custom IP ranges](/guides/custom-ip-ranges).

## Cache

```php
'cache' => [
    'store' => env('EDGE_TRUST_CACHE_STORE', null), // null = default
    'prefix' => env('EDGE_TRUST_CACHE_PREFIX', 'edge-trust'),
    'ttl' => (int) env('EDGE_TRUST_CACHE_TTL', 60 * 60 * 24),
    'stale_ttl' => (int) env('EDGE_TRUST_CACHE_STALE_TTL', 60 * 60 * 24 * 7),
    'lock_seconds' => (int) env('EDGE_TRUST_SYNC_LOCK', 120),
],
```

Resolved ranges are cached after a successful load. HTTP fetches are **never** performed on every request — see [Caching](/concepts/caching).

## Validation

```php
'validation' => [
    'reject_non_global' => true,
    'reject_non_global_custom' => false,
    'min_prefixes_default' => 1,
    'min_prefixes' => [
        'cloudflare' => 5,
        'aws_cloudfront' => 10,
        // …
    ],
    'max_change_percent_default' => 50.0,
],
```

Failed validation aborts an update and preserves the previous archive. Details: [Validation](/concepts/validation) and [Security](/advanced/security).

## Environment variables

Common overrides:

```ini
EDGE_TRUST_MODE=hybrid
EDGE_TRUST_CACHE_STORE=
EDGE_TRUST_CACHE_PREFIX=edge-trust
EDGE_TRUST_CACHE_TTL=86400
EDGE_TRUST_CACHE_STALE_TTL=604800
EDGE_TRUST_SYNC_LOCK=120
EDGE_TRUST_HTTP_TIMEOUT=30
EDGE_TRUST_SCHEDULE_SYNC=true
EDGE_TRUST_SYNC_CRON="0 */6 * * *"
EDGE_TRUST_LOGGING=true
```

Full key reference: [Configuration reference](/reference/config).
