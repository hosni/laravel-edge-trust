# Google Cloud

EdgeTrust can load Google-owned frontend IP ranges from Google's published `goog.json` document.

## Official source

- [https://www.gstatic.com/ipranges/goog.json](https://www.gstatic.com/ipranges/goog.json)

## Enable

```php
'providers' => [
    'google_cloud',
],
```

Provider key: `google_cloud` (underscore).

## Cloud CDN nuance

`goog.json` lists **Google-owned IP ranges**, which is broader than “only my Cloud CDN or HTTPS load balancer frontend.”

Implications:

- Enabling this provider trusts Google frontend ranges as published in `goog.json`, not a private allowlist of a single project’s forwarding rules.
- For Cloud CDN / External HTTPS Load Balancing, confirm that trusting these ranges matches your threat model. In many setups you also need VPC firewall rules, Cloud Armor, or identity-aware controls so traffic cannot reach the origin bypassing the Google frontend.
- If you need a narrower set (for example only specific load-balancer IPs), prefer a [custom provider](/guides/custom-providers) that publishes your exact prefixes.

## Sync

```bash
php artisan edge-trust:sync --provider=google_cloud
```
