# Custom IP Ranges

Use configuration when you need extra trusted proxies (office VPN, private load balancer, local Docker hop) or must exclude a subset of a provider's published ranges.

## Include extra ranges

```ini
EDGE_TRUST_CUSTOM_RANGES=203.0.113.0/24,2001:db8::/32
```

These CIDRs are merged into the resolved trusted proxy list for all modes. You can also set `custom_ranges` in a published config file.

## Docker / nginx inside Compose

When Laravel sits behind nginx (or `nginx-proxy`) on a Docker network, the TCP peer is a **container IP**, not a CDN edge address. CDN providers alone will not trust that hop, so `$request->ip()` stays the Docker peer until you add the network.

Docker’s default bridge is `172.17.0.0/16`. Compose and tools like nginx-proxy usually allocate from the broader private block `172.16.0.0/12` (for example `172.18.0.0/16`, `172.21.0.0/16`).

```ini
# Covers typical Docker bridge + Compose / nginx-proxy networks
EDGE_TRUST_CUSTOM_RANGES=172.16.0.0/12

# Or pin to the networks you actually use (preferred when you know them):
# EDGE_TRUST_CUSTOM_RANGES=172.17.0.0/16,172.21.0.0/16
```

Private custom ranges are allowed by default (`EDGE_TRUST_REJECT_NON_GLOBAL_CUSTOM=false`). Prefer the narrowest CIDRs you can; do not paste `10.0.0.0/8` or `172.16.0.0/12` into production unless that private path is the only way to reach the origin.

## Exclude ranges

```ini
EDGE_TRUST_EXCLUDE_RANGES=198.51.100.0/24
```

Excluded prefixes are removed from the final set after providers and custom ranges are combined.

## Per-provider static ranges

Attach fixed ranges to a custom provider key without writing a fetch implementation:

```php
'custom_provider_ranges' => [
    'my-proxy' => [
        '203.0.113.10/32',
    ],
],
```

For dynamic sources, implement a [custom provider](/guides/custom-providers) instead.

## Validation notes

- Built-in / fetched ranges reject non-global prefixes when `validation.reject_non_global` is `true`.
- Custom ranges use `validation.reject_non_global_custom` (default `false`) so carefully chosen private/lab ranges can be allowed when you need them.

## Verify

```bash
php artisan edge-trust:list
php artisan edge-trust:validate
```
