<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Contracts;

use Hosni\EdgeTrust\Data\ProxyRangeSet;

interface ProxyProvider
{
    /**
     * Unique machine name for this provider (e.g. "cloudflare").
     */
    public function name(): string;

    /**
     * Human-readable display name.
     */
    public function displayName(): string;

    /**
     * Official source URLs used by this provider.
     *
     * @return list<string>
     */
    public function sourceUrls(): array;

    /**
     * Fetch current proxy IP ranges from the upstream source.
     *
     * Implementations must never invent ranges; they parse verified remote payloads.
     */
    public function fetch(): ProxyRangeSet;
}
