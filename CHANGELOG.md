# Changelog

All notable changes to `hosni/laravel-edge-trust` will be documented in this file.

## [Unreleased]

### Added

- Drive common settings from `.env` without publishing config (`EDGE_TRUST_PROVIDERS`, custom/exclude ranges, fallbacks, checksums, sync force, …)

### Changed

- Expand framework support to **Laravel 10+** (previously 11+)
- Make `TrustProxies` middleware compatible with Laravel 10 (no `alwaysTrust*` statics)
- Replace the messy `bin/update-archives.php` script with a Symfony Console command that reuses provider classes and exports commit/release summaries
- Slim `update-proxies` GitHub Action so CI only orchestrates git/gh around those exported artifacts
- Tighten Composer dist contents via `.gitattributes` `export-ignore`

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
