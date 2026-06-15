<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Tests\Fixtures;

use Hosni\EdgeTrust\Providers\AbstractProvider;

final class CustomProxyProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'custom-test';
    }

    public function displayName(): string
    {
        return 'Custom Test';
    }

    public function sourceUrls(): array
    {
        return ['https://example.test/ips'];
    }

    protected function parse(array $bodies): array
    {
        return [
            'ipv4' => ['203.0.113.0/24'],
            'ipv6' => [],
        ];
    }
}
