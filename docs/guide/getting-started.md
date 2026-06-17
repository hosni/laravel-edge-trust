# Getting Started

EdgeTrust keeps Laravel's trusted proxy configuration in sync with the IP ranges published by CDN and edge providers. Instead of hard-coding ranges or trusting every request, you enable the providers you use and let EdgeTrust supply validated CIDR lists to Laravel's `TrustProxies` middleware.

## Requirements

- PHP 8.2 or newer
- Laravel 11, 12, or 13
- Network access from your application (runtime / hybrid modes) or a scheduled sync job when refreshing ranges

## Quick start

1. Install the package:

```bash
composer require hosni/laravel-edge-trust
```

2. Publish the configuration file:

```bash
php artisan vendor:publish --tag=edge-trust-config
```

3. Enable the providers you terminate TLS with (for example Cloudflare):

```php
// config/edge-trust.php

'providers' => [
    'cloudflare',
    // 'aws_cloudfront',
    // 'fastly',
    // 'bunny',
    // 'google_cloud',
    // 'arvancloud',
],
```

Leave `providers` empty to enable every registered provider.

4. Wire EdgeTrust into Laravel's trusted proxies middleware. EdgeTrust does **not** silently replace your middleware stack — see [Trust Proxies](/guides/trust-proxies).

5. Choose a [mode](/concepts/modes) (`bundled`, `runtime`, or `hybrid`) and optionally schedule [sync](/advanced/scheduling).

## What EdgeTrust does

| Concern | Behavior |
| --- | --- |
| Source of truth | Official provider IP list endpoints |
| Delivery | Bundled archives, runtime fetches, or hybrid |
| Safety | Validation, checksums, atomic writes |
| Laravel integration | Supplies CIDRs to `TrustProxies` |

## What EdgeTrust does not do

- It does **not** act as an origin firewall or IP allowlist at the network edge.
- It does **not** auto-replace middleware without an explicit change in your app.
- It does **not** fetch remote IP lists on every HTTP request.

Continue with [Installation](/guide/installation) or jump to [Configuration](/guide/configuration).
