<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Http\Middleware;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;
use ReflectionClass;
use ReflectionProperty;

use function config;
use function is_array;
use function is_int;
use function is_string;

/**
 * EdgeTrust-aware TrustProxies middleware.
 *
 * Replace Illuminate's TrustProxies (do not prepend — both must not run).
 * Or call EdgeTrust::proxies() from a provider boot() / your own proxies()
 * override — never from Laravel 11+ withMiddleware (facades not booted).
 *
 * Compatible with Laravel 10+ (Laravel 11+ static {@see Middleware::at()} /
 * {@see Middleware::withHeaders()} overrides are honored when present).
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
        $always = $this->alwaysTrustProxies();

        if ($always !== null) {
            return $always;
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

    /**
     * Header bitfield trusted from proxies.
     *
     * On Laravel 10 the parent middleware reads {@see $headers} via
     * getTrustedHeaderNames(); this method exists for Laravel 11+ and tests.
     */
    protected function headers(): int
    {
        $always = $this->alwaysTrustHeaders();

        if ($always !== null) {
            return $always;
        }

        return $this->headers;
    }

    /**
     * Laravel 11+ parent static; absent on Laravel 10.
     *
     * @return array<int, string>|string|null
     */
    private function alwaysTrustProxies(): array|string|null
    {
        $property = $this->parentStaticProperty('alwaysTrustProxies');

        if ($property === null) {
            return null;
        }

        $value = $property->getValue();

        if ($value === null || is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            /** @var array<int, string> $value */
            return $value;
        }

        return null;
    }

    /**
     * Laravel 11+ parent static; absent on Laravel 10.
     */
    private function alwaysTrustHeaders(): ?int
    {
        $property = $this->parentStaticProperty('alwaysTrustHeaders');

        if ($property === null) {
            return null;
        }

        $value = $property->getValue();

        return is_int($value) && $value !== 0 ? $value : null;
    }

    private function parentStaticProperty(string $property): ?ReflectionProperty
    {
        $reflection = new ReflectionClass(Middleware::class);

        if (! $reflection->hasProperty($property)) {
            return null;
        }

        $prop = $reflection->getProperty($property);
        $prop->setAccessible(true);

        return $prop;
    }
}
