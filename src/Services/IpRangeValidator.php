<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Hosni\EdgeTrust\Contracts\IpValidator;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Data\ValidationResult;
use Hosni\EdgeTrust\Enums\IpFamily;

final class IpRangeValidator implements IpValidator
{
    /**
     * @param  array<string, mixed>  $defaults
     */
    public function __construct(
        private readonly array $defaults = [],
    ) {}

    public function isValidCidr(string $cidr): bool
    {
        return $this->normalize($cidr) !== null;
    }

    public function family(string $cidr): ?IpFamily
    {
        $normalized = $this->normalize($cidr);

        if ($normalized === null) {
            return null;
        }

        return str_contains($normalized, ':') ? IpFamily::V6 : IpFamily::V4;
    }

    public function normalize(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || str_starts_with($value, '#')) {
            return null;
        }

        if (! str_contains($value, '/')) {
            if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $value . '/32';
            }

            if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return $this->compressIpv6($value) . '/128';
            }

            return null;
        }

        [$ip, $prefix] = explode('/', $value, 2);

        if (! ctype_digit($prefix) && ! (is_numeric($prefix) && (string) (int) $prefix === $prefix)) {
            return null;
        }

        $prefixLength = (int) $prefix;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($prefixLength < 0 || $prefixLength > 32) {
                return null;
            }

            return $ip . '/' . $prefixLength;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($prefixLength < 0 || $prefixLength > 128) {
                return null;
            }

            return $this->compressIpv6($ip) . '/' . $prefixLength;
        }

        return null;
    }

    public function isGlobal(string $cidr): bool
    {
        $normalized = $this->normalize($cidr);

        if ($normalized === null) {
            return false;
        }

        [$ip] = explode('/', $normalized, 2);

        // FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE rejects non-global.
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        if (str_contains($ip, ':')) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | $flags) !== false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | $flags) !== false;
    }

    public function validate(ProxyRangeSet $ranges, array $options = []): ValidationResult
    {
        $merged = array_merge($this->defaults, $options);

        $list = array_merge($ranges->ipv4, $ranges->ipv6);

        $result = $this->validateList($list, $merged);

        if (! ($merged['allow_empty'] ?? false) && $result->validCount() === 0) {
            $errors = $result->errors;
            $errors[] = sprintf('Provider [%s] produced an empty proxy list.', $ranges->provider);

            return new ValidationResult(
                passed: false,
                validIpv4: $result->validIpv4,
                validIpv6: $result->validIpv6,
                errors: $errors,
                warnings: $result->warnings,
                rejected: $result->rejected,
            );
        }

        $minPrefixes = (int) ($merged['min_prefixes'] ?? 0);

        if ($minPrefixes > 0 && $result->validCount() < $minPrefixes) {
            $errors = $result->errors;
            $errors[] = sprintf(
                'Provider [%s] has %d prefixes; minimum required is %d.',
                $ranges->provider,
                $result->validCount(),
                $minPrefixes,
            );

            return new ValidationResult(
                passed: false,
                validIpv4: $result->validIpv4,
                validIpv6: $result->validIpv6,
                errors: $errors,
                warnings: $result->warnings,
                rejected: $result->rejected,
            );
        }

        return $result;
    }

    public function validateList(array $cidrs, array $options = []): ValidationResult
    {
        $options = array_merge($this->defaults, $options);
        $rejectNonGlobal = (bool) ($options['reject_non_global'] ?? true);
        $allowDuplicates = (bool) ($options['allow_duplicates'] ?? false);

        $validIpv4 = [];
        $validIpv6 = [];
        $errors = [];
        $warnings = [];
        $rejected = [];
        $seen = [];

        foreach ($cidrs as $raw) {
            $raw = is_string($raw) ? trim($raw) : '';

            if ($raw === '' || str_starts_with($raw, '#')) {
                continue;
            }

            $normalized = $this->normalize($raw);

            if ($normalized === null) {
                $errors[] = sprintf('Malformed IP/CIDR: [%s]', $raw);
                $rejected[] = $raw;

                continue;
            }

            if (! $allowDuplicates && isset($seen[$normalized])) {
                $warnings[] = sprintf('Duplicate CIDR skipped: [%s]', $normalized);

                continue;
            }

            if ($rejectNonGlobal && ! $this->isGlobal($normalized)) {
                $message = sprintf('Non-global range rejected: [%s]', $normalized);
                $errors[] = $message;
                $rejected[] = $normalized;

                continue;
            }

            $seen[$normalized] = true;
            $family = $this->family($normalized);

            if ($family === IpFamily::V6) {
                $validIpv6[] = $normalized;
            } else {
                $validIpv4[] = $normalized;
            }
        }

        sort($validIpv4);
        sort($validIpv6);

        $passed = $errors === [];

        return new ValidationResult(
            passed: $passed,
            validIpv4: $validIpv4,
            validIpv6: $validIpv6,
            errors: $errors,
            warnings: $warnings,
            rejected: $rejected,
        );
    }

    /**
     * Compare two range sets and determine whether the change exceeds the max percentage.
     *
     * @return array{within_threshold: bool, change_percent: float, previous_count: int, next_count: int}
     */
    public function changeWithinThreshold(ProxyRangeSet $previous, ProxyRangeSet $next, float $maxChangePercent): array
    {
        $previousCount = max(1, $previous->count());
        $nextCount = $next->count();
        $delta = abs($nextCount - $previousCount);
        $percent = ($delta / $previousCount) * 100;

        return [
            'within_threshold' => $percent <= $maxChangePercent,
            'change_percent' => round($percent, 2),
            'previous_count' => $previous->count(),
            'next_count' => $nextCount,
        ];
    }

    private function compressIpv6(string $ip): string
    {
        $packed = inet_pton($ip);

        if ($packed === false) {
            return strtolower($ip);
        }

        $compressed = inet_ntop($packed);

        return $compressed !== false ? strtolower($compressed) : strtolower($ip);
    }
}
