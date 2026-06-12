<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Http\Middleware;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * EdgeTrust-aware TrustProxies middleware.
 *
 * Replace (do not silently stack-overwrite) your application's TrustProxies
 * middleware with this class, or call EdgeTrust::proxies() from your own
 * TrustProxies::proxies() override.
 */
class TrustProxies extends Middleware
{
    /**
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * @var int
     */
    protected $headers;

    public function __construct(
        protected ProxyManager $edgeTrust,
    ) {
        $this->headers = (int) config(
            'edge-trust.headers',
            Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_PREFIX
            | Request::HEADER_X_FORWARDED_AWS_ELB,
        );
    }

    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        if (static::$alwaysTrustProxies !== null) {
            return static::$alwaysTrustProxies;
        }

        if ($this->proxies !== null) {
            return $this->proxies;
        }

        $resolved = $this->edgeTrust->proxies();

        if ($resolved === [] && ! (bool) config('edge-trust.fallback.fail_open_empty', false)) {
            return [];
        }

        return $resolved;
    }

    protected function headers()
    {
        return static::$alwaysTrustHeaders ?: $this->headers;
    }
}
