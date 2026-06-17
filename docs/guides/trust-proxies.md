# Trust Proxies

EdgeTrust supplies CIDR lists for Laravel's trusted proxy configuration. You must wire those lists into your application explicitly.

::: warning
EdgeTrust does **not** silently replace or rewrite your middleware stack. Installing the package alone does not change which proxies Laravel trusts until you configure TrustProxies to use EdgeTrust.
:::

## Option A — `bootstrap/app.php` (Laravel 11 / 12 / 13)

```php
<?php

use Hosni\EdgeTrust\Facades\EdgeTrust;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(
            at: EdgeTrust::proxies(),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );
    })
    ->create();
```

Adjust forwarded headers to match your edge (Cloudflare, CloudFront, Fastly, etc.). The same bitfield defaults live in `config/edge-trust.php` under `headers`.

## Option B — package middleware

Replace your application's TrustProxies middleware with `Hosni\EdgeTrust\Http\Middleware\TrustProxies`. It resolves proxies via `ProxyManager` on each request (from cache / archives — never a remote fetch on the hot path).

How you swap middleware depends on your Laravel version (alias replace, middleware priority, or a custom TrustProxies class that calls `EdgeTrust::proxies()`).

## Do not trust `*`

Avoid configuring Laravel to trust all proxies (`*`) when you sit behind a CDN. Prefer EdgeTrust's explicit CIDR lists for the providers you enable.

## Order of operations

1. Enable providers in `config/edge-trust.php`
2. Choose a [mode](/concepts/modes)
3. Pass `EdgeTrust::proxies()` into TrustProxies, or register the package middleware
4. Restrict origin network access — [Origin firewall](/advanced/origin-firewall)

## Verifying client IPs

```php
Route::get('/debug-ip', function (Request $request) {
    return [
        'ip' => $request->ip(),
        'ips' => $request->ips(),
    ];
});
```

With TrustProxies correctly configured and traffic arriving via your CDN, `$request->ip()` should reflect the end-user address (subject to header trust rules), not only the edge hop.
