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
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Psr\Log\NullLogger;

use function array_keys;
use function array_merge;
use function array_values;
use function config;
use function dirname;
use function is_array;
use function is_string;
use function method_exists;

class EdgeTrustServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/edge-trust.php', 'edge-trust');

        $this->app->singleton(
            IpRangeValidator::class,
            static fn () => new IpRangeValidator((array) config('edge-trust.validation', [])),
        );

        $this->app->bind(IpValidator::class, IpRangeValidator::class);

        $this->app->singleton(ArchiveManager::class, static function (Application $app): ArchiveManager {
            $path = config('edge-trust.archives.path');

            return new ArchiveManager(
                path: is_string($path) ? $path : dirname(__DIR__).'/resources/proxies',
                validator: $app->make(IpRangeValidator::class),
                verifyChecksums: (bool) config('edge-trust.archives.verify_checksums', true),
            );
        });

        $this->app->singleton(
            BundledRepository::class,
            static fn (Application $app) => new BundledRepository($app->make(ArchiveManager::class)),
        );

        $this->app->singleton(RuntimeRepository::class, static function (Application $app): RuntimeRepository {
            $store = config('edge-trust.cache.store');
            $factory = $app->make(CacheFactory::class);

            /** @var CacheRepository $cache */
            $cache = is_string($store) ? $factory->store($store) : $factory->store();

            return new RuntimeRepository(
                cache: $cache,
                prefix: (string) config('edge-trust.cache.prefix', 'edge-trust'),
                ttl: (int) config('edge-trust.cache.ttl', 86400),
                staleTtl: (int) config('edge-trust.cache.stale_ttl', 604800),
            );
        });

        $this->app->singleton(
            RegistryRepository::class,
            static function (Application $app): RegistryRepository {
                $registryUrl = config('edge-trust.registry.url');

                return new RegistryRepository(
                    validator: $app->make(IpRangeValidator::class),
                    registryUrl: is_string($registryUrl) ? $registryUrl : null,
                    httpOptions: (array) config('edge-trust.http', []),
                );
            },
        );

        $this->app->singleton(
            HybridRepository::class,
            static function (Application $app): HybridRepository {
                $logger = new NullLogger;

                if ((bool) config('edge-trust.logging.enabled', true)) {
                    try {
                        $channel = config('edge-trust.logging.channel');
                        $logger = is_string($channel) ? Log::channel($channel) : Log::channel();
                    } catch (\Throwable) {
                        $logger = new NullLogger;
                    }
                }

                return new HybridRepository(
                    runtime: $app->make(RuntimeRepository::class),
                    bundled: $app->make(BundledRepository::class),
                    registry: $app->make(RegistryRepository::class),
                    mode: ProxyMode::tryFrom((string) config('edge-trust.mode', 'hybrid')) ?? ProxyMode::Hybrid,
                    logger: $logger,
                );
            },
        );

        $this->app->singleton(
            ProxyResolver::class,
            static function (Application $app): ProxyResolver {
                $providerClasses = array_merge(
                    (array) config('edge-trust.provider_classes', []),
                    (array) config('edge-trust.custom_providers', []),
                );

                return new ProxyResolver(
                    repository: $app->make(HybridRepository::class),
                    validator: $app->make(IpRangeValidator::class),
                    config: (array) config('edge-trust', []),
                    customRanges: array_values((array) config('edge-trust.custom_ranges', [])),
                    excludeRanges: array_values((array) config('edge-trust.exclude_ranges', [])),
                    availableProviders: array_keys($providerClasses),
                );
            },
        );

        $this->app->singleton(
            ProxySynchronizer::class,
            static function (Application $app): ProxySynchronizer {
                $store = config('edge-trust.cache.store');
                $factory = $app->make(CacheFactory::class);

                /** @var CacheRepository $cache */
                $cache = is_string($store) ? $factory->store($store) : $factory->store();

                $logger = new NullLogger;

                if ((bool) config('edge-trust.logging.enabled', true)) {
                    try {
                        $channel = config('edge-trust.logging.channel');
                        $logger = is_string($channel) ? Log::channel($channel) : Log::channel();
                    } catch (\Throwable) {
                        $logger = new NullLogger;
                    }
                }

                return new ProxySynchronizer(
                    providerFactory: static fn (string $name): ProxyProvider => $app->make(ProxyManager::class)->makeProvider($name),
                    providerNames: static fn (): array => array_values($app->make(ProxyManager::class)->enabledProviders()),
                    repository: $app->make(HybridRepository::class),
                    validator: $app->make(IpRangeValidator::class),
                    cache: $cache,
                    lockPrefix: (string) config('edge-trust.cache.prefix', 'edge-trust').':sync-lock',
                    lockSeconds: (int) config('edge-trust.cache.lock_seconds', 120),
                    validationConfig: (array) config('edge-trust.validation', []),
                    logger: $logger,
                );
            },
        );

        $this->app->singleton(
            ProxyManager::class,
            static fn (Application $app) => new ProxyManager(
                app: $app,
                repository: $app->make(HybridRepository::class),
                resolver: $app->make(ProxyResolver::class),
                synchronizer: $app->make(ProxySynchronizer::class),
                validator: $app->make(IpRangeValidator::class),
                archives: $app->make(ArchiveManager::class),
                builtInProviders: (array) config('edge-trust.provider_classes', []),
                config: (array) config('edge-trust', []),
            ),
        );

        $this->app->alias(ProxyManager::class, 'edge-trust');

        foreach ([
            CloudflareProvider::class,
            AwsCloudFrontProvider::class,
            FastlyProvider::class,
            BunnyProvider::class,
            GoogleCloudProvider::class,
            ArvanCloudProvider::class,
        ] as $providerClass) {
            $this->app->bind(
                $providerClass,
                static fn (Application $app) => new $providerClass(
                    validator: $app->make(IpRangeValidator::class),
                    httpOptions: (array) config('edge-trust.http', []),
                ),
            );
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/edge-trust.php' => config_path('edge-trust.php'),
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

        $app = $this->app;

        $this->app->booted(static function () use ($app): void {
            if (! (bool) config('edge-trust.sync.schedule', true)) {
                return;
            }

            try {
                /** @var Schedule $schedule */
                $schedule = $app->make(Schedule::class);
                $cron = (string) config('edge-trust.sync.cron', '0 */6 * * *');
                $parameters = (bool) config('edge-trust.sync.force', false)
                    ? ['--force' => true]
                    : [];

                $event = $schedule->command(SyncCommand::class, $parameters)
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
}
