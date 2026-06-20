<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Data\SyncResult;
use Hosni\EdgeTrust\Data\ValidationResult;
use Hosni\EdgeTrust\Enums\ProxyMode;
use Hosni\EdgeTrust\Exceptions\ProviderException;
use Hosni\EdgeTrust\Repositories\HybridRepository;
use Illuminate\Contracts\Foundation\Application;

final class ProxyManager
{
    /**
     * @var array<string, ProxyProvider|class-string<ProxyProvider>>
     */
    private array $customProviders = [];

    /**
     * @param  array<string, class-string<ProxyProvider>>  $builtInProviders
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly Application $app,
        private readonly HybridRepository $repository,
        private readonly ProxyResolver $resolver,
        private readonly ProxySynchronizer $synchronizer,
        private readonly IpRangeValidator $validator,
        private readonly ArchiveManager $archives,
        private readonly array $builtInProviders = [],
        private readonly array $config = [],
    ) {
        $this->customProviders = $config['custom_providers'] ?? [];
    }

    /**
     * @param  list<string>|null  $providers
     * @return list<string>
     */
    public function proxies(?array $providers = null): array
    {
        return $this->resolver->resolve($providers);
    }

    /**
     * @param  list<string>|null  $providers
     * @return array<string, ProxyRangeSet>
     */
    public function ranges(?array $providers = null): array
    {
        return $this->resolver->resolveDetailed($providers);
    }

    public function get(string $provider): ?ProxyRangeSet
    {
        return $this->resolver->resolveProvider($provider);
    }

    /**
     * @param  list<string>|null  $providers
     * @return list<SyncResult>
     */
    public function sync(?array $providers = null, bool $force = false): array
    {
        return $this->synchronizer->sync($providers, $force);
    }

    public function syncOne(string $provider, bool $force = false): SyncResult
    {
        return $this->synchronizer->syncOne($provider, $force);
    }

    public function clear(?string $provider = null): void
    {
        if ($provider !== null) {
            $this->repository->forget($provider);

            return;
        }

        foreach ($this->providerNames() as $name) {
            $this->repository->forget($name);
        }
    }

    public function validate(?string $provider = null): ValidationResult
    {
        if ($provider !== null) {
            $set = $this->get($provider);

            if ($set === null) {
                return new ValidationResult(
                    passed: false,
                    errors: [sprintf('No data available for provider [%s]', $provider)],
                );
            }

            return $this->validator->validate($set, $this->config['validation'] ?? []);
        }

        $allErrors = [];
        $allWarnings = [];
        $ipv4 = [];
        $ipv6 = [];

        foreach ($this->ranges() as $set) {
            $result = $this->validator->validate($set, $this->config['validation'] ?? []);
            $allErrors = array_merge($allErrors, $result->errors);
            $allWarnings = array_merge($allWarnings, $result->warnings);
            $ipv4 = array_merge($ipv4, $result->validIpv4);
            $ipv6 = array_merge($ipv6, $result->validIpv6);
        }

        return new ValidationResult(
            passed: $allErrors === [],
            validIpv4: array_values(array_unique($ipv4)),
            validIpv6: array_values(array_unique($ipv6)),
            errors: $allErrors,
            warnings: $allWarnings,
        );
    }

    /**
     * Register a custom provider class.
     *
     * @param  class-string<ProxyProvider>  $providerClass
     */
    public function registerProvider(string $name, string $providerClass): void
    {
        if (! is_subclass_of($providerClass, ProxyProvider::class)) {
            throw new ProviderException(sprintf(
                'Provider class [%s] must implement %s',
                $providerClass,
                ProxyProvider::class,
            ));
        }

        $this->customProviders[$name] = $providerClass;
    }

    /**
     * @return array<string, class-string<ProxyProvider>>
     */
    public function registeredProviders(): array
    {
        /** @var array<string, class-string<ProxyProvider>> $merged */
        $merged = array_merge($this->builtInProviders, $this->customProviders);

        return $merged;
    }

    /**
     * @return list<string>
     */
    public function providerNames(): array
    {
        return array_keys($this->registeredProviders());
    }

    /**
     * @return list<string>
     */
    public function enabledProviders(): array
    {
        return $this->resolver->enabledProviders();
    }

    public function makeProvider(string $name): ProxyProvider
    {
        $class = $this->registeredProviders()[$name] ?? null;

        if ($class === null) {
            throw new ProviderException(sprintf('Provider [%s] is not registered.', $name));
        }

        if ($this->app->bound($class)) {
            /** @var ProxyProvider $instance */
            $instance = $this->app->make($class);

            return $instance;
        }

        /** @var ProxyProvider $instance */
        $instance = $this->app->make($class, [
            'validator' => $this->validator,
            'httpOptions' => $this->config['http'] ?? [],
        ]);

        return $instance;
    }

    public function mode(): ProxyMode
    {
        $mode = $this->config['mode'] ?? 'hybrid';

        return ProxyMode::tryFrom((string) $mode) ?? ProxyMode::Hybrid;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $providers = [];

        foreach ($this->resolver->enabledProviders() as $name) {
            $set = $this->get($name);

            $providers[$name] = [
                'enabled' => true,
                'available' => $set !== null,
                'source' => $set?->source->value,
                'display_name' => $set !== null ? $set->displayName : $name,
                'ipv4_count' => $set?->ipv4Count() ?? 0,
                'ipv6_count' => $set?->ipv6Count() ?? 0,
                'fetched_at' => $set?->fetchedAt,
            ];
        }

        return [
            'mode' => $this->mode()->value,
            'mode_label' => $this->mode()->label(),
            'total_proxies' => count($this->proxies()),
            'providers' => $providers,
            'archives' => [
                'path' => $this->archives->path(),
                'providers' => $this->archives->providers(),
                'generated_at' => $this->archives->manifest()['generated_at'] ?? null,
            ],
        ];
    }

    public function archives(): ArchiveManager
    {
        return $this->archives;
    }

    public function validator(): IpRangeValidator
    {
        return $this->validator;
    }
}
