<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Data;

final class ValidationResult
{
    /**
     * @param  list<string>  $validIpv4
     * @param  list<string>  $validIpv6
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @param  list<string>  $rejected
     */
    public function __construct(
        public readonly bool $passed,
        public readonly array $validIpv4 = [],
        public readonly array $validIpv6 = [],
        public readonly array $errors = [],
        public readonly array $warnings = [],
        public readonly array $rejected = [],
    ) {}

    public function validCount(): int
    {
        return count($this->validIpv4) + count($this->validIpv6);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed,
            'valid_ipv4' => $this->validIpv4,
            'valid_ipv6' => $this->validIpv6,
            'valid_count' => $this->validCount(),
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'rejected' => $this->rejected,
        ];
    }
}
