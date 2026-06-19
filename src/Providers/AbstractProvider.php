<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Providers;

use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Exceptions\ProviderException;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;

use function array_merge;
use function count;
use function implode;
use function is_array;
use function json_decode;
use function sprintf;
use function str_contains;

abstract class AbstractProvider implements ProxyProvider
{
    /**
     * @param  array<string, string|int|bool|null>  $httpOptions
     */
    public function __construct(
        protected readonly IpRangeValidator $validator,
        protected readonly array $httpOptions = [],
        protected readonly ?HttpFactory $http = null,
    ) {}

    abstract public function name(): string;

    abstract public function displayName(): string;

    /**
     * @return list<string>
     */
    abstract public function sourceUrls(): array;

    /**
     * Parse upstream payloads into raw CIDR/host lists before validation.
     *
     * @param  array<string, string>  $bodies  URL => response body
     * @return array{ipv4: list<string>, ipv6: list<string>, metadata?: array<string, string|int|bool|null|list<string>>}
     */
    abstract protected function parse(array $bodies): array;

    public function fetch(): ProxyRangeSet
    {
        $bodies = [];

        foreach ($this->sourceUrls() as $url) {
            $bodies[$url] = $this->download($url);
        }

        $parsed = $this->parse($bodies);
        $ipv4 = $parsed['ipv4'] ?? [];
        $ipv6 = $parsed['ipv6'] ?? [];
        $metadata = $parsed['metadata'] ?? [];

        $all = array_merge($ipv4, $ipv6);
        $validation = $this->validator->validateList($all, [
            'reject_non_global' => (bool) ($this->httpOptions['reject_non_global'] ?? true),
            'allow_duplicates' => false,
        ]);

        if (! $validation->passed && $validation->validCount() === 0) {
            throw new ProviderException(sprintf(
                'Provider [%s] returned no valid IP ranges: %s',
                $this->name(),
                implode('; ', $validation->errors),
            ));
        }

        // Soft failures (some rejected ranges) are allowed if we still have valid data.
        if ($validation->errors !== [] && $validation->validCount() === 0) {
            throw new ProviderException(sprintf(
                'Provider [%s] validation failed: %s',
                $this->name(),
                implode('; ', $validation->errors),
            ));
        }

        return new ProxyRangeSet(
            provider: $this->name(),
            displayName: $this->displayName(),
            ipv4: $validation->validIpv4,
            ipv6: $validation->validIpv6,
            source: ProxySource::Provider,
            fetchedAt: gmdate('c'),
            sourceUrls: $this->sourceUrls(),
            metadata: array_merge($metadata, [
                'validation_warnings' => $validation->warnings,
                'rejected_count' => count($validation->rejected),
            ]),
        );
    }

    protected function download(string $url): string
    {
        $timeout = (int) ($this->httpOptions['timeout'] ?? 30);
        $connectTimeout = (int) ($this->httpOptions['connect_timeout'] ?? 10);
        $userAgent = (string) ($this->httpOptions['user_agent'] ?? 'hosni/laravel-edge-trust');

        try {
            $pending = $this->http
                ? $this->http->timeout($timeout)->connectTimeout($connectTimeout)->withHeaders(['User-Agent' => $userAgent, 'Accept' => '*/*'])
                : Http::timeout($timeout)->connectTimeout($connectTimeout)->withHeaders(['User-Agent' => $userAgent, 'Accept' => '*/*']);

            $response = $pending->get($url);

            if (! $response->successful()) {
                throw new ProviderException(sprintf(
                    'Provider [%s] failed to fetch [%s]: HTTP %d',
                    $this->name(),
                    $url,
                    $response->status(),
                ));
            }

            $body = $response->body();

            if ($body === '') {
                throw new ProviderException(sprintf(
                    'Provider [%s] received an empty response from [%s]',
                    $this->name(),
                    $url,
                ));
            }

            return $body;
        } catch (ProviderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ProviderException(sprintf(
                'Provider [%s] request to [%s] failed: %s',
                $this->name(),
                $url,
                $e->getMessage(),
            ), previous: $e);
        }
    }

    /**
     * @return array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null>>>
     */
    protected function decodeJson(string $body, string $url): array
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ProviderException(sprintf(
                'Provider [%s] received invalid JSON from [%s]: %s',
                $this->name(),
                $url,
                $e->getMessage(),
            ), previous: $e);
        }

        if (! is_array($decoded)) {
            throw new ProviderException(sprintf(
                'Provider [%s] expected a JSON object/array from [%s]',
                $this->name(),
                $url,
            ));
        }

        /** @var array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null>>> $decoded */
        return $decoded;
    }

    /**
     * @param  string|int|float|bool|null|array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null>>  $value
     */
    protected function metaString(string|int|float|bool|null|array $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        return (string) $value;
    }

    /**
     * @param  array<int|string, string|int|float|bool|null|array<int|string, string|int|float|bool|null>>  $values
     * @return list<string>
     */
    protected function stringList(array $values): array
    {
        $out = [];

        foreach ($values as $value) {
            if (is_array($value)) {
                continue;
            }

            $string = (string) $value;

            if ($string !== '') {
                $out[] = $string;
            }
        }

        return $out;
    }

    /**
     * Split a mixed list of CIDRs into ipv4/ipv6 buckets without full validation.
     *
     * @param  list<string>  $cidrs
     * @return array{ipv4: list<string>, ipv6: list<string>}
     */
    protected function splitByFamily(array $cidrs): array
    {
        $ipv4 = [];
        $ipv6 = [];

        foreach ($cidrs as $cidr) {
            $family = $this->validator->family($cidr);

            if ($family === null) {
                // Keep for later validation error reporting.
                if (str_contains($cidr, ':')) {
                    $ipv6[] = $cidr;
                } else {
                    $ipv4[] = $cidr;
                }

                continue;
            }

            if ($family->value === 'ipv6') {
                $ipv6[] = $cidr;
            } else {
                $ipv4[] = $cidr;
            }
        }

        return ['ipv4' => $ipv4, 'ipv6' => $ipv6];
    }
}
