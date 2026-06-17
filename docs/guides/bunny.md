# Bunny CDN

EdgeTrust loads Bunny edge server addresses from Bunny's official system API.

## Official sources

- IPv4: [https://bunnycdn.com/api/system/edgeserverlist](https://bunnycdn.com/api/system/edgeserverlist)
- IPv6: [https://bunnycdn.com/api/system/edgeserverlist/ipv6](https://bunnycdn.com/api/system/edgeserverlist/ipv6)

EdgeTrust combines published IPv4 and IPv6 edge addresses into the trusted set for the `bunny` provider.

## Enable

```php
'providers' => [
    'bunny',
],
```

## Notes

- Ranges reflect Bunny edge servers. Keep them synced if you rely on accurate client IPs behind Bunny.
- Restrict origin access to Bunny where your architecture allows.

## Sync

```bash
php artisan edge-trust:sync --provider=bunny
```
