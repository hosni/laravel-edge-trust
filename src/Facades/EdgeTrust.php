<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Facades;

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Data\SyncResult;
use Hosni\EdgeTrust\Data\ValidationResult;
use Hosni\EdgeTrust\Enums\ProxyMode;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static list<string> proxies(?list<string> $providers = null)
 * @method static array<string, ProxyRangeSet> ranges(?list<string> $providers = null)
 * @method static ProxyRangeSet|null get(string $provider)
 * @method static list<SyncResult> sync(?list<string> $providers = null, bool $force = false)
 * @method static SyncResult syncOne(string $provider, bool $force = false)
 * @method static void clear(?string $provider = null)
 * @method static ValidationResult validate(?string $provider = null)
 * @method static void registerProvider(string $name, string $providerClass)
 * @method static array<string, class-string> registeredProviders()
 * @method static list<string> providerNames()
 * @method static list<string> enabledProviders()
 * @method static \Hosni\EdgeTrust\Contracts\ProxyProvider makeProvider(string $name)
 * @method static ProxyMode mode()
 * @method static array<string, mixed> status()
 * @method static ArchiveManager archives()
 * @method static IpRangeValidator validator()
 *
 * @see ProxyManager
 */
class EdgeTrust extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ProxyManager::class;
    }
}
