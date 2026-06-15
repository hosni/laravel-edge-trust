<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Exceptions\ArchiveException;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\IpRangeValidator;

beforeEach(function () {
    $this->archives = new ArchiveManager(
        path: dirname(__DIR__, 2) . '/resources/proxies',
        validator: new IpRangeValidator(['reject_non_global' => true]),
        verifyChecksums: true,
    );
});

it('loads bundled cloudflare archive with checksum verification', function () {
    $set = $this->archives->load('cloudflare');

    expect($set)->not->toBeNull()
        ->and($set->provider)->toBe('cloudflare')
        ->and($set->ipv4Count())->toBeGreaterThan(0)
        ->and($set->ipv6Count())->toBeGreaterThan(0);
});

it('lists all archived providers from manifest', function () {
    $providers = $this->archives->providers();

    expect($providers)->toContain('cloudflare', 'aws_cloudfront', 'fastly', 'bunny', 'google_cloud', 'arvancloud');
});

it('rejects checksum mismatches', function () {
    $tmp = sys_get_temp_dir() . '/edge-trust-archive-' . uniqid();
    mkdir($tmp);

    $json = json_encode([
        'provider' => 'cloudflare',
        'display_name' => 'Cloudflare',
        'fetched_at' => gmdate('c'),
        'source_urls' => [],
        'ipv4' => ['173.245.48.0/20'],
        'ipv6' => ['2400:cb00::/32'],
        'metadata' => [],
    ], JSON_THROW_ON_ERROR);

    file_put_contents($tmp . '/cloudflare.json', $json . "\n");
    file_put_contents($tmp . '/manifest.json', json_encode([
        'schema_version' => 1,
        'generated_at' => gmdate('c'),
        'providers' => [
            'cloudflare' => [
                'file' => 'cloudflare.json',
                'sha256' => str_repeat('0', 64),
                'ipv4_count' => 1,
                'ipv6_count' => 1,
            ],
        ],
    ], JSON_THROW_ON_ERROR));

    $manager = new ArchiveManager($tmp, new IpRangeValidator, true);

    expect(fn () => $manager->load('cloudflare'))->toThrow(ArchiveException::class);

    array_map('unlink', glob($tmp . '/*') ?: []);
    rmdir($tmp);
});
