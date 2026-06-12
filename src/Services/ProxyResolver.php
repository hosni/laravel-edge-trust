<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Repositories\HybridRepository;

final class ProxyResolver
{
    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $customRanges
     * @param  list<string>  $excludeRanges
     * @param  list<string>  $availableProviders
     */
    public function __construct(
        private readonly HybridRepository $repository,
        private readonly IpRangeValidator $validator,
        private readonly array $config = [],
        private readonly array $customRanges = [],
        private readonly array $excludeRanges = [],
        private readonly array $availableProviders = [],
    ) {}

    /**
     * Resolve the merged trusted proxy CIDR list for request handling.
     *
     * @param  list<string>|null  $providerKeys
     * @return list<string>
     */
    public function resolve(?array $providerKeys = null): array
    {
        $keys = $providerKeys ?? $this->enabledProviders();
        $merged = [];

        foreach ($keys as $key) {
            $set = $this->resolveProvider($key);

            if ($set !== null) {
                foreach ($set->all() as $cidr) {
                    $merged[$cidr] = true;
                }
            }
        }

        foreach ($this->normalizeCustom($this->customRanges) as $cidr) {
            $merged[$cidr] = true;
        }

        foreach ($this->normalizeCustom($this->excludeRanges) as $cidr) {
            unset($merged[$cidr]);
        }

        $result = array_keys($merged);
        sort($result);

        return $result;
    }

    /**
     * @param  list<string>|null  $providerKeys
     * @return array<string, ProxyRangeSet>
     */
    public function resolveDetailed(?array $providerKeys = null): array
    {
        $keys = $providerKeys ?? $this->enabledProviders();
        $result = [];

        foreach ($keys as $key) {
            $set = $this->resolveProvider($key);

            if ($set !== null) {
                $result[$key] = $set;
            }
        }

        return $result;
    }

    public function resolveProvider(string $provider): ?ProxyRangeSet
    {
        $source = $this->sourceFor($provider);

        return match ($source) {
            ProxySource::Bundled => $this->repository->getFromSource($provider, ProxySource::Bundled),
            ProxySource::Registry => $this->repository->getFromSource($provider, ProxySource::Registry),
            ProxySource::Custom => $this->customAsRangeSet($provider),
            ProxySource::Provider,
            ProxySource::RuntimeCache,
            ProxySource::LastKnownGood,
            ProxySource::Config => $this->repository->get($provider),
        };
    }

    /**
     * @return list<string>
     */
    public function enabledProviders(): array
    {
        $configured = $this->config['providers'] ?? null;

        if (is_array($configured) && $configured !== []) {
            return array_values(array_filter(
                array_map('strval', $configured),
                static fn (string $p): bool => $p !== '',
            ));
        }

        return array_values($this->availableProviders);
    }

    public function sourceFor(string $provider): ProxySource
    {
        $perProvider = $this->config['provider_sources'][$provider] ?? null;

        if (is_string($perProvider)) {
            return ProxySource::tryFrom($perProvider) ?? ProxySource::Provider;
        }

        return ProxySource::Provider;
    }

    /**
     * @param  list<string>  $ranges
     * @return list<string>
     */
    private function normalizeCustom(array $ranges): array
    {
        $result = $this->validator->validateList($ranges, [
            'reject_non_global' => (bool) ($this->config['validation']['reject_non_global_custom'] ?? false),
            'allow_duplicates' => false,
        ]);

        return array_merge($result->validIpv4, $result->validIpv6);
    }

    private function customAsRangeSet(string $provider): ?ProxyRangeSet
    {
        $custom = $this->config['custom_provider_ranges'][$provider] ?? [];

        if (! is_array($custom) || $custom === []) {
            return null;
        }

        /** @var list<string> $cidrs */
        $cidrs = array_values(array_map(static fn (mixed $value): string => (string) $value, $custom));

        $validation = $this->validator->validateList(
            $cidrs,
            ['reject_non_global' => false],
        );

        if ($validation->validCount() === 0) {
            return null;
        }

        return new ProxyRangeSet(
            provider: $provider,
            displayName: $provider,
            ipv4: $validation->validIpv4,
            ipv6: $validation->validIpv6,
            source: ProxySource::Custom,
            fetchedAt: gmdate('c'),
        );
    }
}
