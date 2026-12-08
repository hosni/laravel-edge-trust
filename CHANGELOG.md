# Changelog

## 0.1.3 - 2026-12-08

### Changed

- Refresh bundled proxy IP archives from official provider sources.

- `bunny`: IPv4 +0/-3 (606 → 603), IPv6 +0/-0 (350 → 350)
## 0.1.2 - 2026-12-05

### Changed

- Refresh bundled proxy IP archives from official provider sources.

- `bunny`: IPv4 +1/-0 (605 → 606), IPv6 +0/-0 (350 → 350)
## 0.1.1 - 2026-12-04

### Changed

- Refresh bundled proxy IP archives from official provider sources.

- `bunny`: IPv4 +0/-1 (606 → 605), IPv6 +0/-0 (350 → 350)
All notable changes to `hosni/laravel-edge-trust` will be documented in this file.

## [Unreleased]

### Fixed

- Document that `EdgeTrust::proxies()` must not be called from Laravel 11+ `withMiddleware` (runs before facades / provider boot; crashes Artisan).
- Recommend `$middleware->replace(...)` over `prepend` / `trustProxies(at: EdgeTrust::proxies())`; prepend leaves Illuminate's TrustProxies in the stack and clears trusted proxies.

## [0.1.0] - 2026-06-25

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
- Drive common settings from `.env` without publishing config (`EDGE_TRUST_PROVIDERS`, custom/exclude ranges, fallbacks, checksums, sync force, …)
- Symfony Console `bin/update-archives.php` that reuses provider classes and exports CI commit/release summaries
- Pest tests, PHPStan (Larastan) level 8, Laravel Pint

### Changed

- Expand framework support to **Laravel 10+** / 11 / 12 / 13
- Make `TrustProxies` middleware compatible with Laravel 10 (no `alwaysTrust*` statics)
- Slim `update-proxies` GitHub Action so CI only orchestrates git/gh around exported artifacts
- Tighten Composer dist contents via `.gitattributes` `export-ignore`
- Stream `edge-trust:sync` / `update` output per provider and harden sync locks
