<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

use function is_array;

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

        $addresses = $payload['addresses'] ?? [];
        $ipv6Addresses = $payload['ipv6_addresses'] ?? [];

        return [
            'ipv4' => is_array($addresses) ? $this->stringList($addresses) : [],
            'ipv6' => is_array($ipv6Addresses) ? $this->stringList($ipv6Addresses) : [],
            'metadata' => [
                'format' => 'fastly-public-ip-list',
            ],
        ];
    }
}
