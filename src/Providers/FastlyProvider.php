<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

final class FastlyProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'fastly';
    }

    public function displayName(): string
    {
        return 'Fastly';
    }

    public function sourceUrls(): array
    {
        return [
            'https://api.fastly.com/public-ip-list',
        ];
    }

    protected function parse(array $bodies): array
    {
        $url = $this->sourceUrls()[0];
        $payload = $this->decodeJson($bodies[$url] ?? '', $url);

        $ipv4 = array_values(array_filter(
            array_map('strval', $payload['addresses'] ?? []),
            static fn (string $v): bool => $v !== '',
        ));

        $ipv6 = array_values(array_filter(
            array_map('strval', $payload['ipv6_addresses'] ?? []),
            static fn (string $v): bool => $v !== '',
        ));

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'fastly-public-ip-list',
            ],
        ];
    }
}
