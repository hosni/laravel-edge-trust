# Fastly

EdgeTrust loads Fastly public IP addresses from Fastly's official API.

## Official source

- [https://api.fastly.com/public-ip-list](https://api.fastly.com/public-ip-list)

## Enable

```php
'providers' => [
    'fastly',
],
```

## Usage

Enable Fastly only when Fastly terminates TLS (or otherwise proxies) in front of your Laravel origin. Combine with Fastly origin shielding / ACLs so the origin is not publicly reachable outside Fastly when possible.

## Sync

```bash
php artisan edge-trust:sync --provider=fastly
```
