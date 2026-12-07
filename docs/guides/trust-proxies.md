# Trust Proxies

EdgeTrust supplies CIDR lists for Laravel's trusted proxy configuration. You must wire those lists into your application explicitly.

::: warning
EdgeTrust does **not** silently replace or rewrite your middleware stack. Installing the package alone does not change which proxies Laravel trusts until you configure TrustProxies to use EdgeTrust.
:::

Supported package targets are **Laravel 10+**. The registration style differs by framework major; use the section that matches your app.

## When EdgeTrust is available

Laravel 11+ runs the `withMiddleware` callback while **resolving** the HTTP or Console kernel — **before** `RegisterFacades` and **before** service providers boot.

That means:

| Call site | Safe to use EdgeTrust? |
|-----------|-------------------------|
| `bootstrap/app.php` → `withMiddleware` (any facade / container resolve of EdgeTrust) | **No** — facade root unset; artisan dies with `A facade root has not been set` |
| `bootstrap/app.php` → `$middleware->replace(...)` with class names only | **Yes** — only registers middleware classes |
| Package `TrustProxies` middleware `handle()` (per request) | **Yes** — app is fully booted |
| `AppServiceProvider::boot()` / any provider `boot()` | **Yes** — facades and config are ready |
| Controllers, routes, jobs, Artisan commands | **Yes** |

`EdgeTrust::proxies()` is for request-time or boot-time code — **not** for the body of `withMiddleware`.

## Laravel 11+ (`withMiddleware`)

### Recommended — replace the global middleware class

Laravel already registers `Illuminate\Http\Middleware\TrustProxies` in the default global stack. **Replace** it with EdgeTrust's class. Proxies are resolved on each request from cache / bundled archives (never a remote fetch on the request path).

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->replace(
            \Illuminate\Http\Middleware\TrustProxies::class,
            \Hosni\EdgeTrust\Http\Middleware\TrustProxies::class,
        );
    })
    ->create();
```

Adjust forwarded headers to match your edge. Defaults also live in `config/edge-trust.php` under `headers`.

::: danger Do not prepend
`$middleware->prepend(Hosni\EdgeTrust\Http\Middleware\TrustProxies::class)` leaves **both** middleware in the stack. EdgeTrust sets trusted proxies first; Illuminate's `TrustProxies` then runs, clears them with `setTrustedProxies([])`, and (with an empty `$proxies` / `trustedproxy.proxies`) leaves `Request::getTrustedProxies()` empty.
:::

### Alternative — freeze CIDRs at boot on Illuminate's middleware

If you prefer to keep Illuminate's middleware and call `$middleware->trustProxies()`, pass a **literal** in `withMiddleware` (for example `'*'`), or set the static after boot:

```php
// app/Providers/AppServiceProvider.php

use Hosni\EdgeTrust\Facades\EdgeTrust;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

public function boot(): void
{
    TrustProxies::at(EdgeTrust::proxies());
    TrustProxies::withHeaders(
        Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PREFIX
        | Request::HEADER_X_FORWARDED_AWS_ELB,
    );
}
```

::: warning
`TrustProxies::at(EdgeTrust::proxies())` snapshots the list when `boot()` runs. Under Octane / Swoole, workers keep that snapshot until reload — prefer the **replace** middleware approach when using `runtime` / `hybrid` sync.
:::

This is also why the following **does not work** (and crashes Artisan):

```php
// BROKEN — withMiddleware runs before facades / providers
$middleware->trustProxies(at: EdgeTrust::proxies());
```

## Laravel 10 (`app/Http/Kernel.php`)

Laravel 10 still uses the HTTP kernel middleware stack.

### Replace the global middleware entry

```php
// app/Http/Kernel.php

protected $middleware = [
    // \Illuminate\Http\Middleware\TrustProxies::class,
    \Hosni\EdgeTrust\Http\Middleware\TrustProxies::class,
    // ...
];
```

### Or keep your app class and override `proxies()`

```php
namespace App\Http\Middleware;

use Hosni\EdgeTrust\Facades\EdgeTrust;
use Illuminate\Http\Middleware\TrustProxies as Middleware;

class TrustProxies extends Middleware
{
    protected function proxies()
    {
        return EdgeTrust::proxies();
    }
}
```

Ensure that class remains registered in `$middleware` (replace Illuminate's entry — do not register both).

## Laravel 9 and earlier

EdgeTrust's Composer constraints require **Laravel 10+**. Apps on Laravel 9 or below should upgrade the framework first.

If you are still on Laravel 9 while planning an upgrade, the wiring pattern matches Laravel 10: register TrustProxies in `app/Http/Kernel.php` and return `EdgeTrust::proxies()` from `proxies()`. Do not expect package support, tests, or security fixes on those majors.

Laravel 8 and earlier often used `fideloper/proxy` instead of `Illuminate\Http\Middleware\TrustProxies`. That stack is outside EdgeTrust's supported surface.

## Package middleware behavior

`Hosni\EdgeTrust\Http\Middleware\TrustProxies` resolves proxies via `ProxyManager` on each request from cache / bundled archives — **never** a remote fetch on the request path.

## Do not trust `*`

Avoid configuring Laravel to trust all proxies (`*`) when you sit behind a CDN. Prefer EdgeTrust's explicit CIDR lists for the providers you enable.

## Order of operations

1. Enable providers via `EDGE_TRUST_PROVIDERS` (or published config)
2. Choose a [mode](/concepts/modes)
3. **Replace** Illuminate's TrustProxies with the package middleware (or call `TrustProxies::at(EdgeTrust::proxies())` from a service provider `boot()`)
4. Restrict origin network access — [Origin firewall](/advanced/origin-firewall)

## Verifying client IPs

```php
use Illuminate\Http\Request;

Route::get('/debug-ip', function (Request $request) {
    return [
        'ip' => $request->ip(),
        'ips' => $request->ips(),
        'trusted_proxies' => $request::getTrustedProxies(),
    ];
});
```

With TrustProxies correctly configured and traffic arriving via your CDN, `$request->ip()` should reflect the end-user address (subject to header trust rules), not only the edge hop.

Local Docker / nginx-proxy peers are usually **not** in CDN CIDR lists. `getTrustedProxies()` can be non-empty while `$request->ip()` still shows the container hop until the TCP peer is an enabled provider range (or you add that hop via `EDGE_TRUST_CUSTOM_RANGES`, e.g. `172.16.0.0/12` — see [Custom IP ranges](/guides/custom-ip-ranges)).
