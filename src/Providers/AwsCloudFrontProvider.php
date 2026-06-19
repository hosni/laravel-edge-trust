<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

use function is_array;
use function is_string;

final class AwsCloudFrontProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'aws_cloudfront';
    }

    public function displayName(): string
    {
        return 'AWS CloudFront';
    }

    public function sourceUrls(): array
    {
        return [
            'https://ip-ranges.amazonaws.com/ip-ranges.json',
        ];
    }

    protected function parse(array $bodies): array
    {
        $url = $this->sourceUrls()[0];
        $payload = $this->decodeJson($bodies[$url] ?? '', $url);

        $ipv4 = [];
        $ipv6 = [];

        $prefixes = $payload['prefixes'] ?? [];
        $ipv6Prefixes = $payload['ipv6_prefixes'] ?? [];

        if (is_array($prefixes)) {
            foreach ($prefixes as $prefix) {
                if (! is_array($prefix) || ($prefix['service'] ?? null) !== 'CLOUDFRONT') {
                    continue;
                }

                if (isset($prefix['ip_prefix']) && is_string($prefix['ip_prefix']) && $prefix['ip_prefix'] !== '') {
                    $ipv4[] = $prefix['ip_prefix'];
                }
            }
        }

        if (is_array($ipv6Prefixes)) {
            foreach ($ipv6Prefixes as $prefix) {
                if (! is_array($prefix) || ($prefix['service'] ?? null) !== 'CLOUDFRONT') {
                    continue;
                }

                if (isset($prefix['ipv6_prefix']) && is_string($prefix['ipv6_prefix']) && $prefix['ipv6_prefix'] !== '') {
                    $ipv6[] = $prefix['ipv6_prefix'];
                }
            }
        }

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'aws-ip-ranges-json',
                'syncToken' => $this->metaString($payload['syncToken'] ?? null),
                'createDate' => $this->metaString($payload['createDate'] ?? null),
                'service_filter' => 'CLOUDFRONT',
            ],
        ];
    }
}
