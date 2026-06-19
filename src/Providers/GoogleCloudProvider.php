<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

use function is_array;
use function is_string;

final class GoogleCloudProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'google_cloud';
    }

    public function displayName(): string
    {
        return 'Google Cloud';
    }

    public function sourceUrls(): array
    {
        return [
            'https://www.gstatic.com/ipranges/goog.json',
        ];
    }

    protected function parse(array $bodies): array
    {
        $url = $this->sourceUrls()[0];
        $payload = $this->decodeJson($bodies[$url] ?? '', $url);

        $ipv4 = [];
        $ipv6 = [];

        $prefixes = $payload['prefixes'] ?? [];

        if (is_array($prefixes)) {
            foreach ($prefixes as $prefix) {
                if (! is_array($prefix)) {
                    continue;
                }

                if (isset($prefix['ipv4Prefix']) && is_string($prefix['ipv4Prefix']) && $prefix['ipv4Prefix'] !== '') {
                    $ipv4[] = $prefix['ipv4Prefix'];
                }

                if (isset($prefix['ipv6Prefix']) && is_string($prefix['ipv6Prefix']) && $prefix['ipv6Prefix'] !== '') {
                    $ipv6[] = $prefix['ipv6Prefix'];
                }
            }
        }

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'gstatic-goog-json',
                'syncToken' => $this->metaString($payload['syncToken'] ?? null),
                'creationTime' => $this->metaString($payload['creationTime'] ?? null),
                'limitation' => 'Uses goog.json Google-owned ranges commonly associated with Google frontends/CDN. This is broader than Cloud CDN edge ranges specifically and may include other Google services.',
            ],
        ];
    }
}
