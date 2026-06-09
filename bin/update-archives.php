#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Regenerate bundled proxy archives under resources/proxies/.
 *
 * Usage:
 *   php bin/update-archives.php
 *   php bin/update-archives.php --from-cache=/tmp
 *   php bin/update-archives.php --provider=cloudflare
 *
 * By default fetches from official provider URLs. Pass --from-cache=DIR to
 * read pre-downloaded payloads (useful offline / in CI fixtures):
 *   DIR/cf-v4.txt, cf-v6.txt, aws.json, fastly.json, bunny.json,
 *   bunny6.json, goog.json, arvan.txt
 */
$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Providers\ArvanCloudProvider;
use Hosni\EdgeTrust\Providers\AwsCloudFrontProvider;
use Hosni\EdgeTrust\Providers\BunnyProvider;
use Hosni\EdgeTrust\Providers\CloudflareProvider;
use Hosni\EdgeTrust\Providers\FastlyProvider;
use Hosni\EdgeTrust\Providers\GoogleCloudProvider;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Http\Client\Factory as HttpFactory;

$options = getopt('', ['from-cache::', 'provider::', 'output::', 'allow-partial', 'diff-json::', 'help']);

if (isset($options['help'])) {
    echo <<<'HELP'
Regenerate EdgeTrust bundled archives.

  --from-cache=DIR   Load payloads from cached files instead of HTTP
  --provider=KEY     Only regenerate one provider
  --output=DIR       Archive output directory (default: resources/proxies)
  --allow-partial    Continue when a provider fails (default: all-or-nothing)
  --diff-json=FILE   Write per-provider IPv4/IPv6 add/remove diff vs previous archives
  --help             Show this help

HELP;

    exit(0);
}

$allowPartial = isset($options['allow-partial']);
$diffJsonPath = isset($options['diff-json']) ? (string) $options['diff-json'] : null;

$validator = new IpRangeValidator([
    'reject_non_global' => true,
]);

$output = $options['output'] ?? $root . '/resources/proxies';
$archives = new ArchiveManager($output, $validator, verifyChecksums: false);
$http = new HttpFactory;
$httpOptions = [
    'timeout' => 60,
    'connect_timeout' => 15,
    'user_agent' => 'hosni/laravel-edge-trust-archive-updater',
    'reject_non_global' => true,
];

$cacheDir = isset($options['from-cache']) ? rtrim((string) $options['from-cache'], '/') : null;

/**
 * @return array<string, callable(): ProxyRangeSet>
 */
$builders = [
    'cloudflare' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            return buildFromFiles(
                provider: 'cloudflare',
                displayName: 'Cloudflare',
                sourceUrls: ['https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6'],
                ipv4: lines(file_get_contents($cacheDir . '/cf-v4.txt') ?: ''),
                ipv6: lines(file_get_contents($cacheDir . '/cf-v6.txt') ?: ''),
                validator: $validator,
                metadata: ['format' => 'plain-cidr-lines', 'built_from' => 'cache'],
            );
        }

        return (new CloudflareProvider($validator, $httpOptions, $http))->fetch();
    },
    'aws_cloudfront' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            $payload = json_decode(file_get_contents($cacheDir . '/aws.json') ?: '[]', true, 512, JSON_THROW_ON_ERROR);
            $ipv4 = [];
            $ipv6 = [];

            foreach ($payload['prefixes'] ?? [] as $prefix) {
                if (($prefix['service'] ?? null) === 'CLOUDFRONT' && ! empty($prefix['ip_prefix'])) {
                    $ipv4[] = $prefix['ip_prefix'];
                }
            }

            foreach ($payload['ipv6_prefixes'] ?? [] as $prefix) {
                if (($prefix['service'] ?? null) === 'CLOUDFRONT' && ! empty($prefix['ipv6_prefix'])) {
                    $ipv6[] = $prefix['ipv6_prefix'];
                }
            }

            return buildFromFiles(
                provider: 'aws_cloudfront',
                displayName: 'AWS CloudFront',
                sourceUrls: ['https://ip-ranges.amazonaws.com/ip-ranges.json'],
                ipv4: $ipv4,
                ipv6: $ipv6,
                validator: $validator,
                metadata: [
                    'format' => 'aws-ip-ranges-json',
                    'service_filter' => 'CLOUDFRONT',
                    'built_from' => 'cache',
                    'syncToken' => $payload['syncToken'] ?? null,
                ],
            );
        }

        return (new AwsCloudFrontProvider($validator, $httpOptions, $http))->fetch();
    },
    'fastly' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            $payload = json_decode(file_get_contents($cacheDir . '/fastly.json') ?: '[]', true, 512, JSON_THROW_ON_ERROR);

            return buildFromFiles(
                provider: 'fastly',
                displayName: 'Fastly',
                sourceUrls: ['https://api.fastly.com/public-ip-list'],
                ipv4: array_map('strval', $payload['addresses'] ?? []),
                ipv6: array_map('strval', $payload['ipv6_addresses'] ?? []),
                validator: $validator,
                metadata: ['format' => 'fastly-public-ip-list', 'built_from' => 'cache'],
            );
        }

        return (new FastlyProvider($validator, $httpOptions, $http))->fetch();
    },
    'bunny' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            $v4 = json_decode(file_get_contents($cacheDir . '/bunny.json') ?: '[]', true, 512, JSON_THROW_ON_ERROR);
            $v6 = json_decode(file_get_contents($cacheDir . '/bunny6.json') ?: '[]', true, 512, JSON_THROW_ON_ERROR);

            $ipv4 = [];
            foreach ($v4 as $host) {
                $ipv4[] = $validator->normalize((string) $host) ?? (string) $host;
            }

            $ipv6 = [];
            foreach ($v6 as $host) {
                $ipv6[] = $validator->normalize((string) $host) ?? (string) $host;
            }

            return buildFromFiles(
                provider: 'bunny',
                displayName: 'Bunny CDN',
                sourceUrls: [
                    'https://bunnycdn.com/api/system/edgeserverlist',
                    'https://bunnycdn.com/api/system/edgeserverlist/ipv6',
                ],
                ipv4: $ipv4,
                ipv6: $ipv6,
                validator: $validator,
                metadata: [
                    'format' => 'bunny-edgeserverlist-hosts',
                    'note' => 'Host IPs converted to /32 or /128 CIDR',
                    'built_from' => 'cache',
                ],
            );
        }

        return (new BunnyProvider($validator, $httpOptions, $http))->fetch();
    },
    'google_cloud' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            $payload = json_decode(file_get_contents($cacheDir . '/goog.json') ?: '[]', true, 512, JSON_THROW_ON_ERROR);
            $ipv4 = [];
            $ipv6 = [];

            foreach ($payload['prefixes'] ?? [] as $prefix) {
                if (! empty($prefix['ipv4Prefix'])) {
                    $ipv4[] = $prefix['ipv4Prefix'];
                }
                if (! empty($prefix['ipv6Prefix'])) {
                    $ipv6[] = $prefix['ipv6Prefix'];
                }
            }

            return buildFromFiles(
                provider: 'google_cloud',
                displayName: 'Google Cloud',
                sourceUrls: ['https://www.gstatic.com/ipranges/goog.json'],
                ipv4: $ipv4,
                ipv6: $ipv6,
                validator: $validator,
                metadata: [
                    'format' => 'gstatic-goog-json',
                    'limitation' => 'Uses goog.json Google-owned ranges commonly associated with Google frontends/CDN. This is broader than Cloud CDN edge ranges specifically and may include other Google services.',
                    'built_from' => 'cache',
                    'syncToken' => $payload['syncToken'] ?? null,
                ],
            );
        }

        return (new GoogleCloudProvider($validator, $httpOptions, $http))->fetch();
    },
    'arvancloud' => function () use ($validator, $http, $httpOptions, $cacheDir): ProxyRangeSet {
        if ($cacheDir !== null) {
            $cidrs = lines(file_get_contents($cacheDir . '/arvan.txt') ?: '');
            $ipv4 = [];
            $ipv6 = [];

            foreach ($cidrs as $cidr) {
                $family = $validator->family($cidr);
                if ($family?->value === 'ipv6') {
                    $ipv6[] = $cidr;
                } else {
                    $ipv4[] = $cidr;
                }
            }

            return buildFromFiles(
                provider: 'arvancloud',
                displayName: 'ArvanCloud',
                sourceUrls: ['https://www.arvancloud.ir/fa/ips.txt'],
                ipv4: $ipv4,
                ipv6: $ipv6,
                validator: $validator,
                metadata: ['format' => 'plain-cidr-lines', 'built_from' => 'cache'],
            );
        }

        return (new ArvanCloudProvider($validator, $httpOptions, $http))->fetch();
    },
];

$only = isset($options['provider']) ? (string) $options['provider'] : null;

if ($only !== null && ! isset($builders[$only])) {
    fwrite(STDERR, "Unknown provider [{$only}]\n");
    exit(1);
}

$keys = $only !== null ? [$only] : array_keys($builders);
$manifestProviders = [];

// Preserve existing manifest entries when updating a single provider.
if ($only !== null && is_file($output . '/manifest.json')) {
    try {
        $existing = json_decode(file_get_contents($output . '/manifest.json') ?: '{}', true, 512, JSON_THROW_ON_ERROR);
        $manifestProviders = is_array($existing['providers'] ?? null) ? $existing['providers'] : [];
    } catch (Throwable) {
        $manifestProviders = [];
    }
}

$generatedAt = gmdate('c');
$failures = 0;
$previousSnapshots = [];
$diffs = [];

foreach ($keys as $key) {
    $previousPath = $output . '/' . $key . '.json';

    if (is_file($previousPath)) {
        try {
            $previous = json_decode(file_get_contents($previousPath) ?: '{}', true, 512, JSON_THROW_ON_ERROR);
            $previousSnapshots[$key] = [
                'ipv4' => array_values(array_map('strval', $previous['ipv4'] ?? [])),
                'ipv6' => array_values(array_map('strval', $previous['ipv6'] ?? [])),
            ];
        } catch (Throwable) {
            $previousSnapshots[$key] = ['ipv4' => [], 'ipv6' => []];
        }
    } else {
        $previousSnapshots[$key] = ['ipv4' => [], 'ipv6' => []];
    }
}

foreach ($keys as $key) {
    echo "Updating [{$key}]...\n";

    try {
        $set = $builders[$key]();
        $meta = $archives->write($set);
        $manifestProviders[$key] = $meta;

        $prev = $previousSnapshots[$key];
        $addedV4 = array_values(array_diff($set->ipv4, $prev['ipv4']));
        $removedV4 = array_values(array_diff($prev['ipv4'], $set->ipv4));
        $addedV6 = array_values(array_diff($set->ipv6, $prev['ipv6']));
        $removedV6 = array_values(array_diff($prev['ipv6'], $set->ipv6));

        $diffs[$key] = [
            'ipv4' => [
                'added' => $addedV4,
                'removed' => $removedV4,
                'before' => count($prev['ipv4']),
                'after' => $set->ipv4Count(),
            ],
            'ipv6' => [
                'added' => $addedV6,
                'removed' => $removedV6,
                'before' => count($prev['ipv6']),
                'after' => $set->ipv6Count(),
            ],
            'changed' => $addedV4 !== [] || $removedV4 !== [] || $addedV6 !== [] || $removedV6 !== [],
        ];

        echo sprintf(
            "  wrote %s (%d ipv4, %d ipv6) sha256=%s (+%d/-%d v4, +%d/-%d v6)\n",
            $meta['file'],
            $meta['ipv4_count'],
            $meta['ipv6_count'],
            $meta['sha256'],
            count($addedV4),
            count($removedV4),
            count($addedV6),
            count($removedV6),
        );
    } catch (Throwable $e) {
        $failures++;
        fwrite(STDERR, "  FAILED: {$e->getMessage()}\n");

        if (! $allowPartial) {
            fwrite(STDERR, "Aborting (all-or-nothing). Re-run with --allow-partial to keep successful providers.\n");
            exit(1);
        }
    }
}

if ($failures > 0 && ! $allowPartial) {
    exit(1);
}

ksort($manifestProviders);
$archives->writeManifest($manifestProviders, $generatedAt);

if ($diffJsonPath !== null && $diffJsonPath !== '') {
    $payload = [
        'generated_at' => $generatedAt,
        'providers' => $diffs,
    ];
    file_put_contents(
        $diffJsonPath,
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
    );
    echo "Wrote archive diff to {$diffJsonPath}\n";
}

echo 'Wrote manifest with ' . count($manifestProviders) . " providers.\n";

exit($failures > 0 ? 1 : 0);

/**
 * @param  list<string>  $ipv4
 * @param  list<string>  $ipv6
 * @param  list<string>  $sourceUrls
 * @param  array<string, mixed>  $metadata
 */
function buildFromFiles(
    string $provider,
    string $displayName,
    array $sourceUrls,
    array $ipv4,
    array $ipv6,
    IpRangeValidator $validator,
    array $metadata = [],
): ProxyRangeSet {
    $validation = $validator->validateList(array_merge($ipv4, $ipv6), [
        'reject_non_global' => true,
        'allow_duplicates' => false,
    ]);

    if ($validation->validCount() === 0) {
        throw new RuntimeException("No valid ranges for [{$provider}]: " . implode('; ', $validation->errors));
    }

    if ($validation->errors !== []) {
        fwrite(STDERR, "  warnings/rejects for [{$provider}]: " . implode('; ', $validation->errors) . "\n");
    }

    return new ProxyRangeSet(
        provider: $provider,
        displayName: $displayName,
        ipv4: $validation->validIpv4,
        ipv6: $validation->validIpv6,
        source: ProxySource::Bundled,
        fetchedAt: gmdate('c'),
        sourceUrls: $sourceUrls,
        metadata: $metadata,
    );
}

/**
 * @return list<string>
 */
function lines(string $body): array
{
    $parts = preg_split('/\R/', $body) ?: [];
    $out = [];

    foreach ($parts as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_contains($line, '#')) {
            $line = trim(explode('#', $line, 2)[0]);
        }

        if ($line !== '') {
            $out[] = $line;
        }
    }

    return $out;
}
