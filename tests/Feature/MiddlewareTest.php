<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Http\Middleware\TrustProxies;
use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

it('trusts proxies resolved by edge trust middleware', function () {
    /** @var Router $router */
    $router = app('router');

    $router->get('/edge-trust-ip', function (Request $request) {
        return response()->json([
            'ip' => $request->ip(),
            'trusted' => $request->isFromTrustedProxy(),
        ]);
    })->middleware(TrustProxies::class);

    $proxies = app(ProxyManager::class)->proxies();
    expect($proxies)->not->toBeEmpty();

    $first = $proxies[0];
    // Use a host IP inside a known Cloudflare range for REMOTE_ADDR simulation is hard;
    // instead assert middleware returns the EdgeTrust list via reflection.
    $middleware = app(TrustProxies::class);
    $method = new ReflectionMethod($middleware, 'proxies');
    $resolved = $method->invoke($middleware);

    expect($resolved)->toBeArray()
        ->and($resolved)->toContain('173.245.48.0/20');

    $response = $this->withServerVariables([
        'REMOTE_ADDR' => '173.245.48.1',
    ])->withHeaders([
        'X-Forwarded-For' => '203.0.113.50',
    ])->get('/edge-trust-ip');

    $response->assertOk();
    expect($response->json('ip'))->toBe('203.0.113.50');
});

it('exposes configured header bitfield', function () {
    $middleware = app(TrustProxies::class);
    $method = new ReflectionMethod($middleware, 'headers');

    expect($method->invoke($middleware))->toBeInt();
});
