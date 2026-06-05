<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Enums;

enum ProxyMode: string
{
    case Bundled = 'bundled';
    case Runtime = 'runtime';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::Bundled => 'Bundled archives only',
            self::Runtime => 'Runtime fetch with cache',
            self::Hybrid => 'Hybrid (runtime → last known → bundled)',
        };
    }
}
