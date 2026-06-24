# GitHub Actions

Pinned third-party actions use full commit SHAs (immutable). Tags in comments are for humans only.

| Action | Version | SHA |
| --- | --- | --- |
| `actions/checkout` | v7.0.1 | `3d3c42e5aac5ba805825da76410c181273ba90b1` |
| `actions/setup-node` | v7.2.0 | `8fccf151e3ba8038c300f83b40c8fd1e94f9c5ce` |
| `shivammathur/setup-php` | 2.40.0 | `eb7c497e18156a6bbabfef1d3a82760b9eda3962` |
| `actions/configure-pages` | v6.0.0 | `45bfe0192ca1faeb007ade9deae92b16b8254a0d` |
| `actions/upload-pages-artifact` | v5.0.0 | `fc324d3547104276b827a68afc52ff2a11cc49c9` |
| `actions/deploy-pages` | v5.0.1 | `368f82528645a54fb793d4d04e342629a3f51346` |

## Workflows

- **`tests.yml`** — Pint, PHPStan, Pest on PHP 8.2–8.4 × Laravel 10/11/12 (Laravel 13 when resolvable).
- **`docs.yml`** — Build VitePress and deploy to GitHub Pages on docs changes.
- **`update-proxies.yml`** — Runs `bin/update-archives.php` (Symfony Console); commit message + release notes come from the command’s `--summary-dir` artifacts. CI only tests, commits, tags, and releases.

## Pages setup

1. Repository **Settings → Pages → Source**: GitHub Actions.
2. Ensure `docs/.vitepress/config.mts` keeps `base: '/laravel-edge-trust/'`.
3. Site URL: https://hosni.github.io/laravel-edge-trust
