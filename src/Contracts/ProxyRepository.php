<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Contracts;

use Hosni\EdgeTrust\Data\ProxyRangeSet;

interface ProxyRepository
{
    /**
     * Resolve proxy ranges for a single provider key.
     */
    public function get(string $provider): ?ProxyRangeSet;

    /**
     * Resolve proxy ranges for multiple provider keys.
     *
     * @param  list<string>  $providers
     * @return array<string, ProxyRangeSet>
     */
    public function getMany(array $providers): array;

    /**
     * Persist a validated range set (where the repository supports writes).
     */
    public function put(ProxyRangeSet $ranges): void;

    /**
     * Whether this repository can provide data for the given provider.
     */
    public function has(string $provider): bool;

    /**
     * Clear stored data for a provider, or all providers when null.
     */
    public function forget(?string $provider = null): void;
}
