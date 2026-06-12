<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Repositories;

use Hosni\EdgeTrust\Contracts\ProxyRepository;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Exceptions\ProviderException;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Support\Facades\Http;

/**
 * Loads proxy ranges from a remote registry JSON document.
 *
 * Expected shape:
 * {
 *   "providers": {
 *     "cloudflare": { "ipv4": [...], "ipv6": [...], "display_name": "...", "fetched_at": "..." }
 *   }
 * }
 */
final class RegistryRepository implements ProxyRepository
{
    /**
     * @param  array<string, mixed>  $httpOptions
     * @param  array<string, mixed>|null  $cache
     */
    public function __construct(
        private readonly IpRangeValidator $validator,
        private readonly ?string $registryUrl = null,
        private readonly array $httpOptions = [],
        private ?array $cache = null,
    ) {}

    public function get(string $provider): ?ProxyRangeSet
    {
        $data = $this->load();

        if (! isset($data[$provider]) || ! is_array($data[$provider])) {
            return null;
        }

        $entry = $data[$provider];
        $entry['provider'] = $provider;
        $entry['display_name'] = $entry['display_name'] ?? $provider;

        $set = ProxyRangeSet::fromArray($entry, ProxySource::Registry);
        $validation = $this->validator->validate($set, [
            'reject_non_global' => (bool) ($this->httpOptions['reject_non_global'] ?? true),
            'allow_empty' => false,
        ]);

        if (! $validation->passed || $validation->validCount() === 0) {
            return null;
        }

        return new ProxyRangeSet(
            provider: $set->provider,
            displayName: $set->displayName,
            ipv4: $validation->validIpv4,
            ipv6: $validation->validIpv6,
            source: ProxySource::Registry,
            fetchedAt: $set->fetchedAt,
            sourceUrls: $set->sourceUrls,
            metadata: $set->metadata,
        );
    }

    public function getMany(array $providers): array
    {
        $result = [];

        foreach ($providers as $provider) {
            $set = $this->get($provider);

            if ($set !== null) {
                $result[$provider] = $set;
            }
        }

        return $result;
    }

    public function put(ProxyRangeSet $ranges): void
    {
        // Remote registry is read-only.
    }

    public function has(string $provider): bool
    {
        return $this->get($provider) !== null;
    }

    public function forget(?string $provider = null): void
    {
        $this->cache = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        if ($this->registryUrl === null || $this->registryUrl === '') {
            return $this->cache = [];
        }

        $timeout = (int) ($this->httpOptions['timeout'] ?? 30);

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => (string) ($this->httpOptions['user_agent'] ?? 'hosni/laravel-edge-trust'),
                    'Accept' => 'application/json',
                ])
                ->get($this->registryUrl);

            if (! $response->successful()) {
                throw new ProviderException(sprintf(
                    'Registry fetch failed [%s]: HTTP %d',
                    $this->registryUrl,
                    $response->status(),
                ));
            }

            $decoded = $response->json();

            if (! is_array($decoded)) {
                throw new ProviderException('Registry payload must be a JSON object.');
            }

            $providers = $decoded['providers'] ?? $decoded;

            if (! is_array($providers)) {
                throw new ProviderException('Registry providers key must be an object.');
            }

            return $this->cache = $providers;
        } catch (ProviderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ProviderException(
                'Registry fetch failed: ' . $e->getMessage(),
                previous: $e,
            );
        }
    }
}
