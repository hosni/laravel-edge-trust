<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

use Hosni\EdgeTrust\Exceptions\ProviderException;

final class BunnyProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'bunny';
    }

    public function displayName(): string
    {
        return 'Bunny CDN';
    }

    public function sourceUrls(): array
    {
        return [
            'https://bunnycdn.com/api/system/edgeserverlist',
            'https://bunnycdn.com/api/system/edgeserverlist/ipv6',
        ];
    }

    protected function parse(array $bodies): array
    {
        $urls = $this->sourceUrls();
        $v4 = $this->decodeJsonList($bodies[$urls[0]] ?? '', $urls[0]);
        $v6 = $this->decodeJsonList($bodies[$urls[1]] ?? '', $urls[1]);

        $ipv4 = [];
        foreach ($v4 as $host) {
            $normalized = $this->validator->normalize((string) $host);
            $ipv4[] = $normalized ?? (string) $host;
        }

        $ipv6 = [];
        foreach ($v6 as $host) {
            $normalized = $this->validator->normalize((string) $host);
            $ipv6[] = $normalized ?? (string) $host;
        }

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'bunny-edgeserverlist-hosts',
                'note' => 'Host IPs converted to /32 or /128 CIDR',
            ],
        ];
    }

    /**
     * @return list<string|int|float|bool|null>
     */
    private function decodeJsonList(string $body, string $url): array
    {
        $decoded = $this->decodeJson($body, $url);

        // JSON array encodes as a list; decodeJson always returns array.
        if (! array_is_list($decoded)) {
            throw new ProviderException(sprintf(
                'Provider [%s] expected a JSON array from [%s]',
                $this->name(),
                $url,
            ));
        }

        /** @var list<string|int|float|bool|null> $decoded */
        return $decoded;
    }
}
