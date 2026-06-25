<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Closure;
use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Data\SyncResult;
use Hosni\EdgeTrust\Exceptions\SyncException;
use Hosni\EdgeTrust\Repositories\HybridRepository;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Psr\Log\LoggerInterface;

final class ProxySynchronizer
{
    /**
     * @param  Closure(string): ProxyProvider  $providerFactory
     * @param  Closure(): list<string>  $providerNames
     * @param  array<string, mixed>  $validationConfig
     */
    public function __construct(
        private readonly Closure $providerFactory,
        private readonly Closure $providerNames,
        private readonly HybridRepository $repository,
        private readonly IpRangeValidator $validator,
        private readonly CacheRepository $cache,
        private readonly string $lockPrefix = 'edge-trust:sync-lock',
        private readonly int $lockSeconds = 120,
        private readonly array $validationConfig = [],
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * @param  list<string>|null  $providerKeys
     * @return list<SyncResult>
     */
    public function sync(?array $providerKeys = null, bool $force = false): array
    {
        $keys = $providerKeys ?? ($this->providerNames)();
        $results = [];

        foreach ($keys as $key) {
            $results[] = $this->syncOne($key, $force);
        }

        return $results;
    }

    public function syncOne(string $providerKey, bool $force = false): SyncResult
    {
        $lock = null;

        try {
            $lock = $this->acquireLock($providerKey);

            if ($lock === false) {
                return new SyncResult(
                    provider: $providerKey,
                    success: false,
                    skipped: true,
                    message: 'Sync already in progress (lock not acquired).',
                );
            }

            /** @var ProxyProvider $provider */
            $provider = ($this->providerFactory)($providerKey);
            $fetched = $provider->fetch();

            $minPrefixes = (int) ($this->validationConfig['min_prefixes'][$providerKey]
                ?? $this->validationConfig['min_prefixes_default']
                ?? 1);

            $validation = $this->validator->validate($fetched, [
                'reject_non_global' => (bool) ($this->validationConfig['reject_non_global'] ?? true),
                'allow_empty' => false,
                'min_prefixes' => $minPrefixes,
            ]);

            if (! $validation->passed) {
                $this->logger?->error('EdgeTrust sync validation failed; keeping previous data.', [
                    'provider' => $providerKey,
                    'errors' => $validation->errors,
                ]);

                return new SyncResult(
                    provider: $providerKey,
                    success: false,
                    message: 'Validation failed: ' . implode('; ', $validation->errors),
                    details: ['errors' => $validation->errors, 'rejected' => $validation->rejected],
                );
            }

            $validated = new ProxyRangeSet(
                provider: $fetched->provider,
                displayName: $fetched->displayName,
                ipv4: $validation->validIpv4,
                ipv6: $validation->validIpv6,
                source: $fetched->source,
                fetchedAt: $fetched->fetchedAt,
                sourceUrls: $fetched->sourceUrls,
                metadata: $fetched->metadata,
            );

            $previous = $this->repository->get($providerKey);
            $maxChange = (float) ($this->validationConfig['max_change_percent'][$providerKey]
                ?? $this->validationConfig['max_change_percent_default']
                ?? 50.0);

            if (! $force && $previous !== null && $previous->count() > 0) {
                $change = $this->validator->changeWithinThreshold($previous, $validated, $maxChange);

                if (! $change['within_threshold']) {
                    $message = sprintf(
                        'Change %.2f%% exceeds max %.2f%% (%d → %d); keeping previous data.',
                        $change['change_percent'],
                        $maxChange,
                        $change['previous_count'],
                        $change['next_count'],
                    );

                    $this->logger?->warning('EdgeTrust sync aborted due to change threshold.', [
                        'provider' => $providerKey,
                        'details' => $change,
                    ]);

                    return new SyncResult(
                        provider: $providerKey,
                        success: false,
                        ranges: $previous,
                        message: $message,
                        details: $change,
                    );
                }
            }

            $this->repository->put($validated);

            $this->logger?->info('EdgeTrust sync succeeded.', [
                'provider' => $providerKey,
                'ipv4' => $validated->ipv4Count(),
                'ipv6' => $validated->ipv6Count(),
            ]);

            return new SyncResult(
                provider: $providerKey,
                success: true,
                ranges: $validated,
                message: sprintf(
                    'Synced %d IPv4 and %d IPv6 prefixes.',
                    $validated->ipv4Count(),
                    $validated->ipv6Count(),
                ),
            );
        } catch (\Throwable $e) {
            $this->logger?->error('EdgeTrust sync exception; keeping previous data.', [
                'provider' => $providerKey,
                'exception' => $e->getMessage(),
            ]);

            return new SyncResult(
                provider: $providerKey,
                success: false,
                message: $e->getMessage(),
            );
        } finally {
            $this->releaseLock($lock instanceof Lock ? $lock : null);
        }
    }

    /**
     * @return Lock|false|null Lock when held; false when contended; null when locking is unavailable.
     */
    private function acquireLock(string $providerKey): Lock|false|null
    {
        if (! $this->cache->getStore() instanceof LockProvider) {
            return null;
        }

        try {
            /** @var LockProvider $store */
            $store = $this->cache->getStore();
            $lock = $store->lock($this->lockPrefix . ':' . $providerKey, $this->lockSeconds);

            return $lock->get() ? $lock : false;
        } catch (\Throwable $e) {
            $this->logger?->warning('EdgeTrust sync lock unavailable; continuing without lock.', [
                'provider' => $providerKey,
                'exception' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function releaseLock(?Lock $lock): void
    {
        if ($lock === null) {
            return;
        }

        try {
            $lock->release();
        } catch (\Throwable) {
            // Lock backends (e.g. missing cache_locks table) must not abort sync results.
        }
    }

    /**
     * @param  list<string>|null  $providerKeys
     * @return list<SyncResult>
     *
     * @throws SyncException
     */
    public function syncOrFail(?array $providerKeys = null, bool $force = false): array
    {
        $results = $this->sync($providerKeys, $force);
        $failures = array_values(array_filter(
            $results,
            static fn (SyncResult $r): bool => ! $r->success && ! $r->skipped,
        ));

        if ($failures !== []) {
            throw new SyncException(
                'One or more providers failed to sync: ' . implode(', ', array_map(
                    static fn (SyncResult $r): string => $r->provider,
                    $failures,
                )),
            );
        }

        return $results;
    }
}
