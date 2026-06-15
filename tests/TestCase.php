<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Tests;

use Hosni\EdgeTrust\EdgeTrustServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            EdgeTrustServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('edge-trust.mode', 'bundled');
        $app['config']->set('edge-trust.providers', ['cloudflare']);
        $app['config']->set('edge-trust.sync.schedule', false);
        $app['config']->set('edge-trust.logging.enabled', false);
        $app['config']->set('edge-trust.archives.path', dirname(__DIR__) . '/resources/proxies');
    }
}
