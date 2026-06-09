<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

final class ArvanCloudProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'arvancloud';
    }

    public function displayName(): string
    {
        return 'ArvanCloud';
    }

    public function sourceUrls(): array
    {
        return [
            'https://www.arvancloud.ir/fa/ips.txt',
        ];
    }

    protected function parse(array $bodies): array
    {
        $url = $this->sourceUrls()[0];
        $body = $bodies[$url] ?? '';
        $lines = preg_split('/\R/', $body) ?: [];

        $cidrs = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Strip inline comments.
            if (str_contains($line, '#')) {
                $line = trim(explode('#', $line, 2)[0]);
            }

            if ($line !== '') {
                $cidrs[] = $line;
            }
        }

        return array_merge($this->splitByFamily($cidrs), [
            'metadata' => [
                'format' => 'plain-cidr-lines',
            ],
        ]);
    }
}
