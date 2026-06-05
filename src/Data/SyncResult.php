<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Data;

final class SyncResult
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $provider,
        public readonly bool $success,
        public readonly ?ProxyRangeSet $ranges = null,
        public readonly ?string $message = null,
        public readonly bool $skipped = false,
        public readonly array $details = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'success' => $this->success,
            'skipped' => $this->skipped,
            'message' => $this->message,
            'ipv4_count' => $this->ranges?->ipv4Count(),
            'ipv6_count' => $this->ranges?->ipv6Count(),
            'source' => $this->ranges?->source->value,
            'details' => $this->details,
        ];
    }
}
