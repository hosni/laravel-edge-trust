<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Repositories;

use Hosni\EdgeTrust\Contracts\ProxyRepository;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

final class RuntimeRepository implements ProxyRepository
{
    public function __construct(
        private readonly CacheRepository $cache,
        private readonly string $prefix = 'edge-trust',
        private readonly int $ttl = 86400,
        private readonly int $staleTtl = 604800,
    ) {}

    public function get(string $provider): ?ProxyRangeSet
    {
        $payload = $this->cache->get($this->key($provider));

        if (! is_array($payload)) {
            $payload = $this->cache->get($this->staleKey($provider));
        }

        if (! is_array($payload)) {
            return null;
        }

        $source = isset($payload['_cache_source']) && $payload['_cache_source'] === 'stale'
            ? ProxySource::LastKnownGood
            : ProxySource::RuntimeCache;

        // Prefer explicit source if present.
        if (isset($payload['source']) && is_string($payload['source'])) {
            $source = ProxySource::tryFrom($payload['source']) ?? $source;
        }

        return ProxyRangeSet::fromArray($payload, $source);
    }

    public function getMany(array $providers): array
    {
        $result = [];

        foreach ($providers as $provider) {
            $set = $this->get($provider);

            if ($set !== null) {
                $result[$provider] = $set;
            }
        }

        return $result;
    }

    public function put(ProxyRangeSet $ranges): void
    {
        if ($ranges->isEmpty()) {
            return;
        }

        $payload = $ranges->toArray();
        $payload['source'] = ProxySource::RuntimeCache->value;

        $this->cache->put($this->key($ranges->provider), $payload, $this->ttl);

        // Last-known-good copy with longer TTL for hybrid fallback.
        $stale = $payload;
        $stale['source'] = ProxySource::LastKnownGood->value;
        $stale['_cache_source'] = 'stale';
        $this->cache->put($this->staleKey($ranges->provider), $stale, $this->staleTtl);
    }

    public function has(string $provider): bool
    {
        return $this->get($provider) !== null;
    }

    public function forget(?string $provider = null): void
    {
        if ($provider !== null) {
            $this->cache->forget($this->key($provider));
            $this->cache->forget($this->staleKey($provider));

            return;
        }

        // Without a known provider list we can only clear by explicit key patterns
        // when the underlying store supports it; callers should pass providers.
    }

    /**
     * @param  list<string>  $providers
     */
    public function forgetMany(array $providers): void
    {
        foreach ($providers as $provider) {
            $this->forget($provider);
        }
    }

    public function getFresh(string $provider): ?ProxyRangeSet
    {
        $payload = $this->cache->get($this->key($provider));

        if (! is_array($payload)) {
            return null;
        }

        return ProxyRangeSet::fromArray($payload, ProxySource::RuntimeCache);
    }

    public function getLastKnownGood(string $provider): ?ProxyRangeSet
    {
        $payload = $this->cache->get($this->staleKey($provider));

        if (! is_array($payload)) {
            return null;
        }

        return ProxyRangeSet::fromArray($payload, ProxySource::LastKnownGood);
    }

    private function key(string $provider): string
    {
        return $this->prefix . ':runtime:' . $provider;
    }

    private function staleKey(string $provider): string
    {
        return $this->prefix . ':last-good:' . $provider;
    }
}
