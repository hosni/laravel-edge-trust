# Laravel EdgeTrust

[![Build Status](https://img.shields.io/github/actions/workflow/status/hosni/laravel-edge-trust/tests.yml?branch=master&label=tests)](https://github.com/hosni/laravel-edge-trust/actions)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%208-brightgreen)](https://phpstan.org)
[![Latest Version](https://img.shields.io/packagist/v/hosni/laravel-edge-trust)](https://packagist.org/packages/hosni/laravel-edge-trust)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP Version](https://img.shields.io/packagist/php-v/hosni/laravel-edge-trust)](https://packagist.org/packages/hosni/laravel-edge-trust)

**Automatically manage trusted proxy IP ranges for Laravel applications.**

EdgeTrust keeps your `TrustProxies` middleware aligned with real CDN / edge network address ranges. It ships verified bundled archives, can refresh them on a schedule into cache, and never performs HTTP on the request path.

## Features

- Built-in providers: **Cloudflare**, **AWS CloudFront**, **Fastly**, **Bunny CDN**, **Google Cloud** (`goog.json`), **ArvanCloud**
- Modes: `bundled` · `runtime` · `hybrid` (recommended)
- Atomic sync with validation, non-global rejection, duplicate detection, min-prefix and max-change safeguards
- Runtime cache with stale / last-known-good fallback (array, file, redis, database, …)
- Artisan commands for sync, status, validation, and listing
- Extensible custom providers via `EdgeTrust::registerProvider()`
- PHPStan level 8, Pint, Pest + Orchestra Testbench

## Requirements

- PHP 8.2+
- Laravel 11, 12, or 13

## Installation

```bash
composer require hosni/laravel-edge-trust
```

Publish the config:

```bash
php artisan vendor:publish --tag=edge-trust-config
```

## Quick start

Replace your application `TrustProxies` middleware with EdgeTrust’s (do **not** silently stack both):

```php
// bootstrap/app.php (Laravel 11+)
->withMiddleware(function (Middleware $middleware) {
    $middleware->replace(
        \Illuminate\Http\Middleware\TrustProxies::class,
        \Hosni\EdgeTrust\Http\Middleware\TrustProxies::class,
    );
})
```

Or override `proxies()` in your own middleware:

```php
protected function proxies()
{
    return \Hosni\EdgeTrust\Facades\EdgeTrust::proxies();
}
```

Enable providers in `config/edge-trust.php`:

```php
'mode' => 'hybrid',

'providers' => [
    'cloudflare',
    // 'aws_cloudfront',
    // 'fastly',
    // 'bunny',
    // 'google_cloud',
    // 'arvancloud',
],
```

Schedule refreshes (registered automatically when `sync.schedule` is true):

```bash
php artisan edge-trust:sync
```

## Modes

| Mode | Behaviour |
|------|-----------|
| `bundled` | Package archives only — no HTTP |
| `runtime` | Provider fetch into cache (via sync / scheduler), never per-request |
| `hybrid` | Fresh runtime → last known good → bundled |

Per-provider source overrides: `bundled`, `provider`, `registry`, `custom`.

## Commands

```bash
php artisan edge-trust:sync [--provider=] [--force]
php artisan edge-trust:update [--provider=] [--force]   # alias of sync
php artisan edge-trust:providers
php artisan edge-trust:status [--provider=] [--json]
php artisan edge-trust:validate [--provider=] [--json]
php artisan edge-trust:list [--provider=] [--json]
php artisan edge-trust:clear [--provider=] [--force]
```

Exit codes: `0` success, `1` failure, `2` when all syncs were skipped (lock contention).

## Custom providers

```php
use Hosni\EdgeTrust\Facades\EdgeTrust;
use App\EdgeTrust\MyCustomProxyProvider;

EdgeTrust::registerProvider('my-proxy', MyCustomProxyProvider::class);
```

Implement `Hosni\EdgeTrust\Contracts\ProxyProvider` or extend `AbstractProvider`.

## Provider notes

| Key | Official source | Notes |
|-----|-----------------|-------|
| `cloudflare` | cloudflare.com/ips-v4 · ips-v6 | Plain CIDR lines |
| `aws_cloudfront` | ip-ranges.amazonaws.com | Filtered to `service === CLOUDFRONT` |
| `fastly` | api.fastly.com/public-ip-list | `addresses` + `ipv6_addresses` |
| `bunny` | bunnycdn.com edgeserverlist | Hosts converted to `/32` / `/128` |
| `google_cloud` | gstatic.com/ipranges/goog.json | Google-owned frontend ranges; broader than Cloud CDN-only |
| `arvancloud` | arvancloud.ir/fa/ips.txt | Display name **ArvanCloud** |

## Regenerating bundled archives

```bash
composer update-archives
# or offline from cached downloads:
php bin/update-archives.php --from-cache=/tmp
```

Archives live in `resources/proxies/*.json` with `manifest.json` (schema version, SHA-256 checksums, counts).

## Testing & quality

```bash
composer test
composer analyse
composer format
```

## Security

- Invalid / partial sync payloads are never cached
- Concurrent syncs are lock-guarded to prevent stampedes
- On validation or threshold failure, previous valid data is retained
- Public CDN sources reject non-global ranges by default

## License

MIT — see [LICENSE](LICENSE).
