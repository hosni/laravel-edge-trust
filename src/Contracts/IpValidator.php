<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Contracts;

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Data\ValidationResult;
use Hosni\EdgeTrust\Enums\IpFamily;

interface IpValidator
{
    /**
     * Validate a single CIDR or host IP string.
     */
    public function isValidCidr(string $cidr): bool;

    /**
     * Detect IP family for a CIDR or host.
     */
    public function family(string $cidr): ?IpFamily;

    /**
     * Normalize a host IP to a host CIDR (/32 or /128) or return the CIDR unchanged.
     */
    public function normalize(string $value): ?string;

    /**
     * Whether the range is globally routable (not private/loopback/link-local/etc.).
     */
    public function isGlobal(string $cidr): bool;

    /**
     * Validate a full proxy range set against configured rules.
     *
     * @param  array<string, mixed>  $options
     */
    public function validate(ProxyRangeSet $ranges, array $options = []): ValidationResult;

    /**
     * Validate a list of CIDR strings, splitting into IPv4/IPv6.
     *
     * @param  list<string>  $cidrs
     * @param  array<string, mixed>  $options
     */
    public function validateList(array $cidrs, array $options = []): ValidationResult;
}
