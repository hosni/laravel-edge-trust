<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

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

        foreach ($payload['prefixes'] ?? [] as $prefix) {
            if (($prefix['service'] ?? null) !== 'CLOUDFRONT') {
                continue;
            }

            if (! empty($prefix['ip_prefix']) && is_string($prefix['ip_prefix'])) {
                $ipv4[] = $prefix['ip_prefix'];
            }
        }

        foreach ($payload['ipv6_prefixes'] ?? [] as $prefix) {
            if (($prefix['service'] ?? null) !== 'CLOUDFRONT') {
                continue;
            }

            if (! empty($prefix['ipv6_prefix']) && is_string($prefix['ipv6_prefix'])) {
                $ipv6[] = $prefix['ipv6_prefix'];
            }
        }

        return [
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'metadata' => [
                'format' => 'aws-ip-ranges-json',
                'syncToken' => $payload['syncToken'] ?? null,
                'createDate' => $payload['createDate'] ?? null,
                'service_filter' => 'CLOUDFRONT',
            ],
        ];
    }
}
