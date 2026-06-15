<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Facades\EdgeTrust;
use Hosni\EdgeTrust\Services\ProxyManager;
use Hosni\EdgeTrust\Services\ProxyResolver;
use Hosni\EdgeTrust\Tests\Fixtures\CustomProxyProvider;
use Illuminate\Support\Facades\Http;

it('resolves proxies from bundled archives via facade', function () {
    $proxies = EdgeTrust::proxies();

    expect($proxies)->not->toBeEmpty()
        ->and($proxies)->toContain('173.245.48.0/20');
});

it('reports status', function () {
    $status = EdgeTrust::status();

    expect($status['mode'])->toBe('bundled')
        ->and($status['providers'])->toHaveKey('cloudflare')
        ->and($status['total_proxies'])->toBeGreaterThan(0);
});

it('validates resolved ranges', function () {
    $result = EdgeTrust::validate('cloudflare');

    expect($result->passed)->toBeTrue()
        ->and($result->validCount())->toBeGreaterThan(0);
});

it('syncs a provider into runtime cache with mocked http', function () {
    config()->set('edge-trust.mode', 'hybrid');

    Http::fake([
        'www.cloudflare.com/ips-v4' => Http::response("173.245.48.0/20\n103.21.244.0/22\n103.22.200.0/22\n103.31.4.0/22\n141.101.64.0/18\n", 200),
        'www.cloudflare.com/ips-v6' => Http::response("2400:cb00::/32\n2606:4700::/32\n", 200),
    ]);

    /** @var ProxyManager $manager */
    $manager = app(ProxyManager::class);
    $result = $manager->syncOne('cloudflare', force: true);

    expect($result->success)->toBeTrue()
        ->and($result->ranges)->not->toBeNull()
        ->and($result->ranges->ipv4Count())->toBeGreaterThanOrEqual(5);
});

it('keeps previous data when sync validation fails', function () {
    config()->set('edge-trust.mode', 'hybrid');
    config()->set('edge-trust.validation.min_prefixes.cloudflare', 5);

    Http::fake([
        'www.cloudflare.com/ips-v4' => Http::sequence()
            ->push("173.245.48.0/20\n103.21.244.0/22\n103.22.200.0/22\n103.31.4.0/22\n141.101.64.0/18\n", 200)
            ->push("10.0.0.0/8\n192.168.0.0/16\n", 200),
        'www.cloudflare.com/ips-v6' => Http::sequence()
            ->push("2400:cb00::/32\n", 200)
            ->push("fc00::/7\nfd00::/8\n", 200),
    ]);

    $manager = app(ProxyManager::class);
    $first = $manager->syncOne('cloudflare', force: true);
    expect($first->success)->toBeTrue();

    $failed = $manager->syncOne('cloudflare', force: true);

    expect($failed->success)->toBeFalse($failed->message ?? 'expected sync failure');

    $current = $manager->get('cloudflare');
    expect($current)->not->toBeNull()
        ->and($current->ipv4Count())->toBeGreaterThanOrEqual(4);
});

it('registers a custom provider class', function () {
    EdgeTrust::registerProvider('custom-test', CustomProxyProvider::class);

    expect(EdgeTrust::registeredProviders())->toHaveKey('custom-test')
        ->and(EdgeTrust::makeProvider('custom-test')->displayName())->toBe('Custom Test');
});

it('applies custom and exclude ranges', function () {
    config()->set('edge-trust.custom_ranges', ['203.0.113.0/24']);
    config()->set('edge-trust.exclude_ranges', ['173.245.48.0/20']);

    app()->forgetInstance(ProxyResolver::class);
    app()->forgetInstance(ProxyManager::class);

    $proxies = app(ProxyManager::class)->proxies();

    expect($proxies)->toContain('203.0.113.0/24')
        ->and($proxies)->not->toContain('173.245.48.0/20');
});
