<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxyMode;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Repositories\BundledRepository;
use Hosni\EdgeTrust\Repositories\HybridRepository;
use Hosni\EdgeTrust\Repositories\RegistryRepository;
use Hosni\EdgeTrust\Repositories\RuntimeRepository;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Support\Facades\Http;

it('loads from bundled repository', function () {
    $repo = new BundledRepository(app(ArchiveManager::class));
    $set = $repo->get('cloudflare');

    expect($set)->not->toBeNull()
        ->and($set->source)->toBe(ProxySource::Bundled);
});

it('stores and retrieves runtime cache with last-known-good', function () {
    $cache = cache()->store('array');
    $repo = new RuntimeRepository($cache, 'test-edge', 60, 120);

    $set = new ProxyRangeSet(
        provider: 'cloudflare',
        displayName: 'Cloudflare',
        ipv4: ['173.245.48.0/20'],
        ipv6: [],
        source: ProxySource::Provider,
        fetchedAt: gmdate('c'),
    );

    $repo->put($set);

    expect($repo->getFresh('cloudflare')?->ipv4)->toBe(['173.245.48.0/20'])
        ->and($repo->getLastKnownGood('cloudflare')?->source)->toBe(ProxySource::LastKnownGood);
});

it('hybrid falls back to bundled when runtime empty', function () {
    $archives = app(ArchiveManager::class);
    $hybrid = new HybridRepository(
        runtime: new RuntimeRepository(cache()->store('array'), 'hybrid-test'),
        bundled: new BundledRepository($archives),
        registry: new RegistryRepository(new IpRangeValidator, null),
        mode: ProxyMode::Hybrid,
    );

    $set = $hybrid->get('cloudflare');

    expect($set)->not->toBeNull()
        ->and($set->source)->toBe(ProxySource::Bundled);
});

it('loads registry provider ranges', function () {
    Http::fake([
        'example.test/registry.json' => Http::response(file_get_contents(__DIR__ . '/../Fixtures/registry.json'), 200),
    ]);

    $repo = new RegistryRepository(new IpRangeValidator, 'https://example.test/registry.json');
    $set = $repo->get('cloudflare');

    expect($set)->not->toBeNull()
        ->and($set->source)->toBe(ProxySource::Registry)
        ->and($set->ipv4)->toContain('173.245.48.0/20');
});
