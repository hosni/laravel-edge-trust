<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Data;

final class ProviderArchiveDiff
{
    /**
     * @param  list<string>  $ipv4Added
     * @param  list<string>  $ipv4Removed
     * @param  list<string>  $ipv6Added
     * @param  list<string>  $ipv6Removed
     */
    public function __construct(
        public readonly string $provider,
        public readonly array $ipv4Added,
        public readonly array $ipv4Removed,
        public readonly array $ipv6Added,
        public readonly array $ipv6Removed,
        public readonly int $ipv4Before,
        public readonly int $ipv4After,
        public readonly int $ipv6Before,
        public readonly int $ipv6After,
        public readonly bool $success,
        public readonly ?string $error = null,
    ) {}

    public function changed(): bool
    {
        return $this->ipv4Added !== []
            || $this->ipv4Removed !== []
            || $this->ipv6Added !== []
            || $this->ipv6Removed !== [];
    }

    /**
     * @return array{
     *     provider: string,
     *     success: bool,
     *     error: string|null,
     *     changed: bool,
     *     ipv4: array{added: list<string>, removed: list<string>, before: int, after: int},
     *     ipv6: array{added: list<string>, removed: list<string>, before: int, after: int}
     * }
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'success' => $this->success,
            'error' => $this->error,
            'changed' => $this->changed(),
            'ipv4' => [
                'added' => $this->ipv4Added,
                'removed' => $this->ipv4Removed,
                'before' => $this->ipv4Before,
                'after' => $this->ipv4After,
            ],
            'ipv6' => [
                'added' => $this->ipv6Added,
                'removed' => $this->ipv6Removed,
                'before' => $this->ipv6Before,
                'after' => $this->ipv6After,
            ],
        ];
    }
}
