# Changelog

All notable changes to `hosni/laravel-edge-trust` will be documented in this file.

## [Unreleased]

## [0.1.0] - 2026-06-18

### Added

- Initial release of Laravel EdgeTrust
- Providers: Cloudflare, AWS CloudFront, Fastly, Bunny CDN, Google Cloud (`goog.json`), ArvanCloud
- Resolution modes: bundled, runtime, hybrid
- Bundled archives with manifest checksums under `resources/proxies`
- `TrustProxies` middleware extending Laravel’s illuminate middleware
- Artisan commands: sync, update, providers, status, validate, clear, list
- Cache layer with last-known-good stale fallback and sync locking
- IP/CIDR validation with non-global rejection and sanity thresholds
- Custom provider registration via facade / config
- `bin/update-archives.php` archive regeneration script
- Pest tests, PHPStan (Larastan) level 8, Laravel Pint
