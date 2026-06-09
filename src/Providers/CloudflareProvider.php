<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

final class CloudflareProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'cloudflare';
    }

    public function displayName(): string
    {
        return 'Cloudflare';
    }

    public function sourceUrls(): array
    {
        return [
            'https://www.cloudflare.com/ips-v4',
            'https://www.cloudflare.com/ips-v6',
        ];
    }

    protected function parse(array $bodies): array
    {
        $urls = $this->sourceUrls();
        $v4Body = $bodies[$urls[0]] ?? '';
        $v6Body = $bodies[$urls[1]] ?? '';

        $ipv4 = $this->lines($v4Body);
        $ipv6 = $this->lines($v6Body);

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'plain-cidr-lines',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function lines(string $body): array
    {
        $lines = preg_split('/\R/', $body) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#')));
    }
}
