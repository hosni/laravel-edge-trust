# Cloudflare

EdgeTrust loads Cloudflare edge IP ranges from Cloudflare's official published lists.

## Official sources

- IPv4: [https://www.cloudflare.com/ips-v4](https://www.cloudflare.com/ips-v4)
- IPv6: [https://www.cloudflare.com/ips-v6](https://www.cloudflare.com/ips-v6)

These endpoints are Cloudflare's documented source for proxy IP ranges used when restoring client IPs behind Cloudflare.

## Enable

```ini
EDGE_TRUST_PROVIDERS=cloudflare
```

## TrustProxies

Once Cloudflare is enabled and EdgeTrust is wired into TrustProxies, Laravel will treat matching connecting IPs as trusted proxies and read `X-Forwarded-*` headers accordingly.

```php
$middleware->replace(
    \Illuminate\Http\Middleware\TrustProxies::class,
    \Hosni\EdgeTrust\Http\Middleware\TrustProxies::class,
);
```

Do not call `EdgeTrust::proxies()` inside `withMiddleware`. Exact integration patterns (including boot-time `TrustProxies::at()`) are covered in [Trust Proxies](/guides/trust-proxies).

## Origin firewall reminder

Trusting Cloudflare IPs in Laravel is **not** the same as allowlisting Cloudflare at your origin firewall / security group. If attackers can reach your origin directly, they can spoof forwarded headers unless network-level controls restrict traffic to Cloudflare (or you use authenticated origin pulls / similar controls). See [Origin firewall](/advanced/origin-firewall).

## Sync

```bash
php artisan edge-trust:sync --provider=cloudflare
```

Omit `--provider` to sync all enabled providers.
