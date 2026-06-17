# ArvanCloud

EdgeTrust includes a dedicated provider for [ArvanCloud](https://www.arvancloud.ir) edge IP ranges.

## Display name

**ArvanCloud** (provider key: `arvancloud`)

## Official source

- [https://www.arvancloud.ir/fa/ips.txt](https://www.arvancloud.ir/fa/ips.txt)

## Response format

The endpoint returns a plain-text list of CIDR prefixes (one per line):

- Empty lines are ignored
- Lines starting with `#` are treated as comments
- Inline `#` comments after a CIDR are stripped
- Remaining non-empty tokens are treated as IPv4 or IPv6 CIDRs / hosts and split by family after validation

There is no JSON envelope — EdgeTrust parses this as `plain-cidr-lines`.

## Enable

```php
'providers' => [
    'arvancloud',
],
```

## Typical setup

1. Terminate TLS at ArvanCloud CDN / reverse proxy in front of Laravel.
2. Enable the ArvanCloud provider in `config/edge-trust.php`.
3. Wire EdgeTrust CIDRs into Laravel TrustProxies — see [Trust Proxies](/guides/trust-proxies).
4. Restrict origin firewall rules to ArvanCloud ranges when possible — see [Origin firewall](/advanced/origin-firewall).
5. Schedule sync so ranges stay current — see [Scheduling](/advanced/scheduling).

## Verify

```bash
php artisan edge-trust:providers
php artisan edge-trust:list --provider=arvancloud
php artisan edge-trust:validate
```

## Sync

```bash
php artisan edge-trust:sync --provider=arvancloud
```
