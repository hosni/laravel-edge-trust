<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Repositories;

use Hosni\EdgeTrust\Contracts\ProxyRepository;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxyMode;
use Hosni\EdgeTrust\Enums\ProxySource;
use Psr\Log\LoggerInterface;

final class HybridRepository implements ProxyRepository
{
    public function __construct(
        private readonly RuntimeRepository $runtime,
        private readonly BundledRepository $bundled,
        private readonly RegistryRepository $registry,
        private readonly ProxyMode $mode = ProxyMode::Hybrid,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function get(string $provider): ?ProxyRangeSet
    {
        return match ($this->mode) {
            ProxyMode::Bundled => $this->bundled->get($provider),
            ProxyMode::Runtime => $this->runtimeOnly($provider),
            ProxyMode::Hybrid => $this->hybrid($provider),
        };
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
        $this->runtime->put($ranges);
    }

    public function has(string $provider): bool
    {
        return $this->get($provider) !== null;
    }

    public function forget(?string $provider = null): void
    {
        $this->runtime->forget($provider);
        $this->registry->forget($provider);
    }

    /**
     * Resolve using an explicit per-provider source preference.
     */
    public function getFromSource(string $provider, ProxySource $source): ?ProxyRangeSet
    {
        return match ($source) {
            ProxySource::Bundled => $this->bundled->get($provider),
            ProxySource::RuntimeCache, ProxySource::LastKnownGood, ProxySource::Provider => $this->runtime->get($provider),
            ProxySource::Registry => $this->registry->get($provider),
            ProxySource::Custom, ProxySource::Config => null,
        };
    }

    private function runtimeOnly(string $provider): ?ProxyRangeSet
    {
        $fresh = $this->runtime->getFresh($provider);

        if ($fresh !== null) {
            return $fresh;
        }

        $stale = $this->runtime->getLastKnownGood($provider);

        if ($stale !== null) {
            $this->logger?->warning('EdgeTrust: using last-known-good runtime cache.', [
                'provider' => $provider,
            ]);

            return $stale;
        }

        return null;
    }

    private function hybrid(string $provider): ?ProxyRangeSet
    {
        $fresh = $this->runtime->getFresh($provider);

        if ($fresh !== null && ! $fresh->isEmpty()) {
            return $fresh;
        }

        $stale = $this->runtime->getLastKnownGood($provider);

        if ($stale !== null && ! $stale->isEmpty()) {
            $this->logger?->info('EdgeTrust: hybrid fallback to last-known-good.', [
                'provider' => $provider,
            ]);

            return $stale;
        }

        $bundled = $this->bundled->get($provider);

        if ($bundled !== null) {
            $this->logger?->info('EdgeTrust: hybrid fallback to bundled archive.', [
                'provider' => $provider,
            ]);
        }

        return $bundled;
    }
}
