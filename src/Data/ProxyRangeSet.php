<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Data;

use Hosni\EdgeTrust\Enums\ProxySource;
use JsonSerializable;

use function array_map;
use function array_merge;
use function array_values;
use function count;
use function is_array;

final class ProxyRangeSet implements JsonSerializable
{
    /**
     * @param  list<string>  $ipv4
     * @param  list<string>  $ipv6
     * @param  list<string>  $sourceUrls
     * @param  array<string, string|int|bool|null|list<string>>  $metadata
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $displayName,
        public readonly array $ipv4,
        public readonly array $ipv6,
        public readonly ProxySource $source,
        public readonly ?string $fetchedAt = null,
        public readonly array $sourceUrls = [],
        public readonly array $metadata = [],
    ) {}

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return array_values(array_merge($this->ipv4, $this->ipv6));
    }

    public function count(): int
    {
        return count($this->ipv4) + count($this->ipv6);
    }

    public function ipv4Count(): int
    {
        return count($this->ipv4);
    }

    public function ipv6Count(): int
    {
        return count($this->ipv6);
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    /**
     * @return array{
     *     provider: string,
     *     display_name: string,
     *     fetched_at: string|null,
     *     source: string,
     *     source_urls: list<string>,
     *     ipv4: list<string>,
     *     ipv6: list<string>,
     *     ipv4_count: int,
     *     ipv6_count: int,
     *     metadata: array<string, string|int|bool|null|list<string>>
     * }
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'display_name' => $this->displayName,
            'fetched_at' => $this->fetchedAt,
            'source' => $this->source->value,
            'source_urls' => $this->sourceUrls,
            'ipv4' => $this->ipv4,
            'ipv6' => $this->ipv6,
            'ipv4_count' => $this->ipv4Count(),
            'ipv6_count' => $this->ipv6Count(),
            'metadata' => $this->metadata,
        ];
    }

    /**
     * @param  array{
     *     provider?: string,
     *     display_name?: string,
     *     fetched_at?: string|null,
     *     source?: string,
     *     source_urls?: list<string|int>,
     *     ipv4?: list<string|int>,
     *     ipv6?: list<string|int>,
     *     metadata?: array<string, string|int|bool|null|list<string>>
     * }  $data
     */
    public static function fromArray(array $data, ?ProxySource $source = null): self
    {
        return new self(
            provider: (string) ($data['provider'] ?? 'unknown'),
            displayName: (string) ($data['display_name'] ?? $data['provider'] ?? 'Unknown'),
            ipv4: array_values(array_map('strval', $data['ipv4'] ?? [])),
            ipv6: array_values(array_map('strval', $data['ipv6'] ?? [])),
            source: $source ?? ProxySource::tryFrom((string) ($data['source'] ?? '')) ?? ProxySource::Bundled,
            fetchedAt: isset($data['fetched_at']) ? (string) $data['fetched_at'] : null,
            sourceUrls: array_values(array_map('strval', $data['source_urls'] ?? [])),
            metadata: is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
        );
    }

    /**
     * @return array{
     *     provider: string,
     *     display_name: string,
     *     fetched_at: string|null,
     *     source: string,
     *     source_urls: list<string>,
     *     ipv4: list<string>,
     *     ipv6: list<string>,
     *     ipv4_count: int,
     *     ipv6_count: int,
     *     metadata: array<string, string|int|bool|null|list<string>>
     * }
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function withSource(ProxySource $source): self
    {
        return new self(
            provider: $this->provider,
            displayName: $this->displayName,
            ipv4: $this->ipv4,
            ipv6: $this->ipv6,
            source: $source,
            fetchedAt: $this->fetchedAt,
            sourceUrls: $this->sourceUrls,
            metadata: $this->metadata,
        );
    }
}
