# GitHub Actions

Pinned third-party actions use full commit SHAs (immutable). Tags in comments are for humans only.

| Action | Version | SHA |
| --- | --- | --- |
| `actions/checkout` | v4.2.2 | `11bd71901bbe5b1630ceea73d27597364c9af683` |
| `actions/setup-node` | v4.2.0 | `1d0ff469b7ec7b3cb9d8673fde0c81c44821de2a` |
| `shivammathur/setup-php` | 2.40.0 | `eb7c497e18156a6bbabfef1d3a82760b9eda3962` |
| `actions/configure-pages` | v5.0.0 | `983d7736d9b0ae728b81ab479565c72886d7745b` |
| `actions/upload-pages-artifact` | v3.0.1 | `56afc609e74202658d3ffba0e8f6dda462b719fa` |
| `actions/deploy-pages` | v4.0.5 | `d6db90164ac5ed86f2b6aed7e0febac5b3c0c03e` |

## Workflows

- **`tests.yml`** — Pint, PHPStan, Pest on PHP 8.2–8.4 × Laravel 10/11/12 (Laravel 13 when resolvable).
- **`docs.yml`** — Build VitePress and deploy to GitHub Pages on docs changes.
- **`update-proxies.yml`** — Runs `bin/update-archives.php` (Symfony Console); commit message + release notes come from the command’s `--summary-dir` artifacts. CI only tests, commits, tags, and releases.

## Pages setup

1. Repository **Settings → Pages → Source**: GitHub Actions.
2. Ensure `docs/.vitepress/config.mts` keeps `base: '/laravel-edge-trust/'`.
3. Site URL: https://hosni.github.io/laravel-edge-trust
