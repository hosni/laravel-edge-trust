# API Reference

High-level PHP API for EdgeTrust. Types live under `Hosni\EdgeTrust`.

## Service container

```php
use Hosni\EdgeTrust\Services\ProxyManager;

$manager = app(ProxyManager::class);

$cidrs = $manager->proxies();
```

The facade (`Hosni\EdgeTrust\Facades\EdgeTrust`) proxies to `ProxyManager`.

## Proxy provider contract

Custom providers implement `Hosni\EdgeTrust\Contracts\ProxyProvider`:

```php
namespace Hosni\EdgeTrust\Contracts;

use Hosni\EdgeTrust\Data\ProxyRangeSet;

interface ProxyProvider
{
    public function name(): string;

    public function displayName(): string;

    /** @return list<string> */
    public function sourceUrls(): array;

    public function fetch(): ProxyRangeSet;
}
```

Most custom providers should extend `Hosni\EdgeTrust\Providers\AbstractProvider` and implement `parse()` instead of re-implementing HTTP download logic.

Register with:

```php
EdgeTrust::registerProvider('my-proxy', MyCustomProxyProvider::class);
```

or via `config/edge-trust.php`:

```php
'custom_providers' => [
    'my-proxy' => \App\EdgeTrust\MyCustomProxyProvider::class,
],
```

## ProxyRangeSet

`Hosni\EdgeTrust\Data\ProxyRangeSet` holds validated IPv4 / IPv6 CIDR lists plus metadata (`provider`, `displayName`, `source`, `fetchedAt`, `sourceUrls`).

```php
$set = EdgeTrust::get('cloudflare');

$all = $set?->all() ?? [];
$v4 = $set?->ipv4 ?? [];
$v6 = $set?->ipv6 ?? [];
```

## Validation API

```php
$result = EdgeTrust::validate();

if (! $result->passed) {
    // inspect failures — do not activate bad archives
}
```

## Sync API

```php
EdgeTrust::sync();
EdgeTrust::syncOne('cloudflare');
EdgeTrust::sync(['cloudflare', 'fastly'], force: true);
```

Mirrors Artisan `edge-trust:sync`: fetch → validate → cache / archive update → preserve previous on failure.

## TrustProxies middleware

`Hosni\EdgeTrust\Http\Middleware\TrustProxies` extends Laravel's middleware and resolves proxies via `ProxyManager`. Replace Illuminate's TrustProxies with this class via `$middleware->replace(...)`, or call `TrustProxies::at(EdgeTrust::proxies())` from a service provider `boot()` / your own override — never from `withMiddleware`. See [Trust Proxies](/guides/trust-proxies).
