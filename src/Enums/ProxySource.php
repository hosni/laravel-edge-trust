<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Enums;

enum ProxySource: string
{
    case Bundled = 'bundled';
    case Provider = 'provider';
    case Registry = 'registry';
    case Custom = 'custom';
    case RuntimeCache = 'runtime_cache';
    case LastKnownGood = 'last_known_good';
    case Config = 'config';

    public function label(): string
    {
        return match ($this) {
            self::Bundled => 'Bundled archive',
            self::Provider => 'Live provider fetch',
            self::Registry => 'Remote registry',
            self::Custom => 'Custom ranges',
            self::RuntimeCache => 'Runtime cache',
            self::LastKnownGood => 'Last known good',
            self::Config => 'Configuration',
        };
    }
}
