# Commands Reference

All commands are invoked via Artisan:

```bash
php artisan edge-trust:<command>
```

## `edge-trust:sync`

Fetch official sources for enabled providers, validate, and refresh runtime caches / archives according to package behavior.

```bash
php artisan edge-trust:sync
php artisan edge-trust:sync --provider=cloudflare
php artisan edge-trust:sync --force
```

| Option | Description |
| --- | --- |
| `--provider=` | Limit sync to a single provider key |
| `--force` | Bypass max-change-percent sanity checks |

## `edge-trust:update`

Alias of `edge-trust:sync`.

```bash
php artisan edge-trust:update
php artisan edge-trust:update --provider=fastly --force
```

## `edge-trust:providers`

List registered providers and whether each is enabled by config.

```bash
php artisan edge-trust:providers
```

## `edge-trust:status`

Show current mode, cache/archive status, and proxy counts.

```bash
php artisan edge-trust:status
php artisan edge-trust:status --provider=cloudflare
php artisan edge-trust:status --json
```

## `edge-trust:validate`

Validate currently resolved proxy ranges.

```bash
php artisan edge-trust:validate
php artisan edge-trust:validate --provider=arvancloud
php artisan edge-trust:validate --json
```

## `edge-trust:clear`

Clear runtime / last-known-good proxy caches.

```bash
php artisan edge-trust:clear
php artisan edge-trust:clear --provider=cloudflare
php artisan edge-trust:clear --force
```

## `edge-trust:list`

Print resolved CIDR lists for enabled providers (or one provider).

```bash
php artisan edge-trust:list
php artisan edge-trust:list --provider=fastly
php artisan edge-trust:list --json
```
