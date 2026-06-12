<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Repositories;

use Hosni\EdgeTrust\Contracts\ProxyRepository;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Services\ArchiveManager;

final class BundledRepository implements ProxyRepository
{
    public function __construct(
        private readonly ArchiveManager $archives,
    ) {}

    public function get(string $provider): ?ProxyRangeSet
    {
        $set = $this->archives->load($provider);

        return $set?->withSource(ProxySource::Bundled);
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
        // Bundled archives are read-only at runtime.
    }

    public function has(string $provider): bool
    {
        return $this->archives->has($provider);
    }

    public function forget(?string $provider = null): void
    {
        // No-op: bundled archives cannot be cleared at runtime.
    }
}
