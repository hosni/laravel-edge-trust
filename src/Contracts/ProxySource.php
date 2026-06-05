<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Contracts;

use Hosni\EdgeTrust\Data\ProxyRangeSet;

/**
 * A named source that can supply proxy ranges without being a live HTTP provider
 * (e.g. bundled archives, custom config ranges, registries).
 */
interface ProxySource
{
    public function name(): string;

    public function get(string $provider): ?ProxyRangeSet;
}
