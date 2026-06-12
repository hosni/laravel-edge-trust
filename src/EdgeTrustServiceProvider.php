<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust;

use Hosni\EdgeTrust\Console\Commands\ClearCommand;
use Hosni\EdgeTrust\Console\Commands\ListCommand;
use Hosni\EdgeTrust\Console\Commands\ProvidersCommand;
use Hosni\EdgeTrust\Console\Commands\StatusCommand;
use Hosni\EdgeTrust\Console\Commands\SyncCommand;
use Hosni\EdgeTrust\Console\Commands\UpdateCommand;
use Hosni\EdgeTrust\Console\Commands\ValidateCommand;
use Hosni\EdgeTrust\Contracts\IpValidator;
use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Enums\ProxyMode;
use Hosni\EdgeTrust\Providers\ArvanCloudProvider;
use Hosni\EdgeTrust\Providers\AwsCloudFrontProvider;
use Hosni\EdgeTrust\Providers\BunnyProvider;
use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Hosni\EdgeTrust\Providers\FastlyProvider;
use Hosni\EdgeTrust\Providers\GoogleCloudProvider;
use Hosni\EdgeTrust\Repositories\BundledRepository;
use Hosni\EdgeTrust\Repositories\HybridRepository;
use Hosni\EdgeTrust\Repositories\RegistryRepository;
use Hosni\EdgeTrust\Repositories\RuntimeRepository;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Hosni\EdgeTrust\Services\ProxyManager;
use Hosni\EdgeTrust\Services\ProxyResolver;
use Hosni\EdgeTrust\Services\ProxySynchronizer;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class EdgeTrustServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/edge-trust.php', 'edge-trust');

        $this->app->singleton(IpRangeValidator::class, function () {
            return new IpRangeValidator(config('edge-trust.validation', []));
        });

        $this->app->bind(IpValidator::class, IpRangeValidator::class);

        $this->app->singleton(ArchiveManager::class, function ($app) {
            $path = config('edge-trust.archives.path') ?: dirname(__DIR__) . '/resources/proxies';

            return new ArchiveManager(
                path: $path,
                validator: $app->make(IpRangeValidator::class),
                verifyChecksums: (bool) config('edge-trust.archives.verify_checksums', true),
            );
        });

        $this->app->singleton(BundledRepository::class, function ($app) {
            return new BundledRepository($app->make(ArchiveManager::class));
        });

        $this->app->singleton(RuntimeRepository::class, function ($app) {
            $store = config('edge-trust.cache.store');

            /** @var CacheRepository $cache */
            $cache = $store
                ? $app->make('cache')->store($store)
                : $app->make('cache')->store();

            return new RuntimeRepository(
                cache: $cache,
                prefix: (string) config('edge-trust.cache.prefix', 'edge-trust'),
                ttl: (int) config('edge-trust.cache.ttl', 86400),
                staleTtl: (int) config('edge-trust.cache.stale_ttl', 604800),
            );
        });

        $this->app->singleton(RegistryRepository::class, function ($app) {
            return new RegistryRepository(
                validator: $app->make(IpRangeValidator::class),
                registryUrl: config('edge-trust.registry.url'),
                httpOptions: config('edge-trust.http', []),
            );
        });

        $this->app->singleton(HybridRepository::class, function ($app) {
            $mode = ProxyMode::tryFrom((string) config('edge-trust.mode', 'hybrid')) ?? ProxyMode::Hybrid;

            return new HybridRepository(
                runtime: $app->make(RuntimeRepository::class),
                bundled: $app->make(BundledRepository::class),
                registry: $app->make(RegistryRepository::class),
                mode: $mode,
                logger: $this->logger($app),
            );
        });

        $this->app->singleton(ProxyResolver::class, function ($app) {
            $providerClasses = array_merge(
                config('edge-trust.provider_classes', []),
                config('edge-trust.custom_providers', []),
            );

            return new ProxyResolver(
                repository: $app->make(HybridRepository::class),
                validator: $app->make(IpRangeValidator::class),
                config: config('edge-trust'),
                customRanges: array_values(config('edge-trust.custom_ranges', [])),
                excludeRanges: array_values(config('edge-trust.exclude_ranges', [])),
                availableProviders: array_keys($providerClasses),
            );
        });

        $this->app->singleton(ProxySynchronizer::class, function ($app) {
            $providerClasses = array_merge(
                config('edge-trust.provider_classes', []),
                config('edge-trust.custom_providers', []),
            );

            $store = config('edge-trust.cache.store');
            /** @var CacheRepository $cache */
            $cache = $store
                ? $app->make('cache')->store($store)
                : $app->make('cache')->store();

            return new ProxySynchronizer(
                providerFactory: function (string $name) use ($app): ProxyProvider {
                    return $app->make(ProxyManager::class)->makeProvider($name);
                },
                providerNames: function () use ($app): array {
                    return array_values($app->make(ProxyManager::class)->providerNames());
                },
                repository: $app->make(HybridRepository::class),
                validator: $app->make(IpRangeValidator::class),
                cache: $cache,
                lockPrefix: (string) config('edge-trust.cache.prefix', 'edge-trust') . ':sync-lock',
                lockSeconds: (int) config('edge-trust.cache.lock_seconds', 120),
                validationConfig: config('edge-trust.validation', []),
                logger: $this->logger($app),
            );
        });

        $this->app->singleton(ProxyManager::class, function ($app) {
            return new ProxyManager(
                app: $app,
                repository: $app->make(HybridRepository::class),
                resolver: $app->make(ProxyResolver::class),
                synchronizer: $app->make(ProxySynchronizer::class),
                validator: $app->make(IpRangeValidator::class),
                archives: $app->make(ArchiveManager::class),
                builtInProviders: config('edge-trust.provider_classes', []),
                config: config('edge-trust'),
            );
        });

        $this->app->alias(ProxyManager::class, 'edge-trust');

        // Bind concrete providers so Http options + validator are injected.
        foreach ([
            CloudflareProvider::class,
            AwsCloudFrontProvider::class,
            FastlyProvider::class,
            BunnyProvider::class,
            GoogleCloudProvider::class,
            ArvanCloudProvider::class,
        ] as $providerClass) {
            $this->app->bind($providerClass, function ($app) use ($providerClass) {
                return new $providerClass(
                    validator: $app->make(IpRangeValidator::class),
                    httpOptions: config('edge-trust.http', []),
                );
            });
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/edge-trust.php' => config_path('edge-trust.php'),
            ], 'edge-trust-config');

            $this->commands([
                SyncCommand::class,
                UpdateCommand::class,
                ProvidersCommand::class,
                StatusCommand::class,
                ValidateCommand::class,
                ClearCommand::class,
                ListCommand::class,
            ]);
        }

        $this->app->booted(function () {
            if (! (bool) config('edge-trust.sync.schedule', true)) {
                return;
            }

            if (! $this->app->bound(Schedule::class) && ! $this->app->resolved(Schedule::class)) {
                // Schedule may not exist in all contexts (e.g. unit tests without console kernel).
            }

            try {
                /** @var Schedule $schedule */
                $schedule = $this->app->make(Schedule::class);
                $cron = (string) config('edge-trust.sync.cron', '0 */6 * * *');
                $force = (bool) config('edge-trust.sync.force', false);

                $event = $schedule->command('edge-trust:sync' . ($force ? ' --force' : ''))
                    ->cron($cron)
                    ->name('edge-trust-sync')
                    ->withoutOverlapping();

                if (method_exists($event, 'onOneServer')) {
                    $event->onOneServer();
                }
            } catch (\Throwable) {
                // Scheduler unavailable in this runtime.
            }
        });
    }

    private function logger(Application $app): LoggerInterface
    {
        if (! (bool) config('edge-trust.logging.enabled', true)) {
            return new NullLogger;
        }

        try {
            $channel = config('edge-trust.logging.channel');

            return $channel ? Log::channel($channel) : Log::channel();
        } catch (\Throwable) {
            return new NullLogger;
        }
    }
}
