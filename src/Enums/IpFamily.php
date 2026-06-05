<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Enums;

enum IpFamily: string
{
    case V4 = 'ipv4';
    case V6 = 'ipv6';
}
