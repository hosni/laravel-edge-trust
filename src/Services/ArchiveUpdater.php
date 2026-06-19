<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Data\ArchiveUpdateSummary;
use Hosni\EdgeTrust\Data\ProviderArchiveDiff;
use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Exceptions\ArchiveException;
use Illuminate\Http\Client\Factory as HttpFactory;

use function array_diff;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function gmdate;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function mkdir;
use function preg_replace;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function trim;

final class ArchiveUpdater
{
    /**
     * Official source URL => optional offline cache filename (for --from-cache).
     *
     * @var array<string, string>
     */
    private const CACHE_FILES = [
        'https://www.cloudflare.com/ips-v4' => 'cf-v4.txt',
        'https://www.cloudflare.com/ips-v6' => 'cf-v6.txt',
        'https://ip-ranges.amazonaws.com/ip-ranges.json' => 'aws.json',
        'https://api.fastly.com/public-ip-list' => 'fastly.json',
        'https://bunnycdn.com/api/system/edgeserverlist' => 'bunny.json',
        'https://bunnycdn.com/api/system/edgeserverlist/ipv6' => 'bunny6.json',
        'https://www.gstatic.com/ipranges/goog.json' => 'goog.json',
        'https://www.arvancloud.ir/fa/ips.txt' => 'arvan.txt',
    ];

    /**
     * @param  array<string, class-string<ProxyProvider>>  $providerClasses
     * @param  array<string, string|int|bool|null>  $httpOptions
     */
    public function __construct(
        private readonly ArchiveManager $archives,
        private readonly IpRangeValidator $validator,
        private readonly array $providerClasses,
        private readonly HttpFactory $http,
        private readonly array $httpOptions = [],
    ) {}

    /**
     * @param  list<string>|null  $onlyProviders
     */
    public function update(
        ?array $onlyProviders = null,
        bool $allowPartial = false,
        ?string $fromCache = null,
    ): ArchiveUpdateSummary {
        if ($fromCache !== null) {
            $this->fakeHttpFromCache($fromCache);
        }

        $keys = $onlyProviders ?? array_keys($this->providerClasses);
        $generatedAt = gmdate('c');
        $diffs = [];
        $failures = [];
        $manifestProviders = $this->seedManifestProviders($onlyProviders);

        foreach ($keys as $key) {
            if (! isset($this->providerClasses[$key])) {
                $failures[] = $key;
                $diffs[] = new ProviderArchiveDiff(
                    provider: $key,
                    ipv4Added: [],
                    ipv4Removed: [],
                    ipv6Added: [],
                    ipv6Removed: [],
                    ipv4Before: 0,
                    ipv4After: 0,
                    ipv6Before: 0,
                    ipv6After: 0,
                    success: false,
                    error: sprintf('Unknown provider [%s]', $key),
                );

                if (! $allowPartial) {
                    break;
                }

                continue;
            }

            $previous = $this->previousRanges($key);

            try {
                $provider = $this->makeProvider($key);
                $fetched = $provider->fetch();
                $set = $fetched->withSource(ProxySource::Bundled);
                $meta = $this->archives->write($set);
                $manifestProviders[$key] = $meta;

                $diff = $this->diff($key, $previous, $set, success: true);
                $diffs[] = $diff;
            } catch (\Throwable $e) {
                $failures[] = $key;
                $diffs[] = new ProviderArchiveDiff(
                    provider: $key,
                    ipv4Added: [],
                    ipv4Removed: [],
                    ipv6Added: [],
                    ipv6Removed: [],
                    ipv4Before: count($previous['ipv4']),
                    ipv4After: count($previous['ipv4']),
                    ipv6Before: count($previous['ipv6']),
                    ipv6After: count($previous['ipv6']),
                    success: false,
                    error: $e->getMessage(),
                );

                if (! $allowPartial) {
                    return new ArchiveUpdateSummary(
                        generatedAt: $generatedAt,
                        providers: $diffs,
                        failures: $failures,
                    );
                }
            }
        }

        if ($failures !== [] && ! $allowPartial) {
            return new ArchiveUpdateSummary(
                generatedAt: $generatedAt,
                providers: $diffs,
                failures: $failures,
            );
        }

        ksort($manifestProviders);
        $this->archives->writeManifest($manifestProviders, $generatedAt);

        return new ArchiveUpdateSummary(
            generatedAt: $generatedAt,
            providers: $diffs,
            failures: $failures,
        );
    }

    public function writeSummaryDirectory(string $directory, ArchiveUpdateSummary $summary): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new ArchiveException(sprintf('Unable to create summary directory [%s]', $directory));
        }

        file_put_contents(
            $directory . '/summary.json',
            json_encode($summary->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        );
        file_put_contents($directory . '/changed', $summary->changed() ? "true\n" : "false\n");
        file_put_contents($directory . '/commit-message.txt', $summary->commitMessage() . "\n");
        file_put_contents($directory . '/release-notes.md', $summary->releaseNotes());
        file_put_contents($directory . '/changelog-entry.md', $summary->changelogEntry());
    }

    public function loadSummary(string $directory): ArchiveUpdateSummary
    {
        $path = $directory . '/summary.json';

        if (! is_file($path)) {
            throw new ArchiveException(sprintf('Summary file not found at [%s]', $path));
        }

        /** @var array{
         *     generated_at?: string,
         *     previous_version?: string|null,
         *     new_version?: string|null,
         *     failures?: list<string>,
         *     providers?: array<string, array{
         *         provider?: string,
         *         success?: bool,
         *         error?: string|null,
         *         ipv4?: array{added?: list<string>, removed?: list<string>, before?: int, after?: int},
         *         ipv6?: array{added?: list<string>, removed?: list<string>, before?: int, after?: int}
         *     }>
         * } $payload
         */
        $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $diffs = [];

        foreach ($payload['providers'] ?? [] as $key => $entry) {
            $diffs[] = new ProviderArchiveDiff(
                provider: (string) ($entry['provider'] ?? $key),
                ipv4Added: array_values(array_map('strval', $entry['ipv4']['added'] ?? [])),
                ipv4Removed: array_values(array_map('strval', $entry['ipv4']['removed'] ?? [])),
                ipv6Added: array_values(array_map('strval', $entry['ipv6']['added'] ?? [])),
                ipv6Removed: array_values(array_map('strval', $entry['ipv6']['removed'] ?? [])),
                ipv4Before: (int) ($entry['ipv4']['before'] ?? 0),
                ipv4After: (int) ($entry['ipv4']['after'] ?? 0),
                ipv6Before: (int) ($entry['ipv6']['before'] ?? 0),
                ipv6After: (int) ($entry['ipv6']['after'] ?? 0),
                success: (bool) ($entry['success'] ?? false),
                error: isset($entry['error']) && is_string($entry['error']) ? $entry['error'] : null,
            );
        }

        return new ArchiveUpdateSummary(
            generatedAt: (string) ($payload['generated_at'] ?? gmdate('c')),
            providers: $diffs,
            failures: array_values(array_map('strval', $payload['failures'] ?? [])),
            previousVersion: isset($payload['previous_version']) && is_string($payload['previous_version'])
                ? $payload['previous_version']
                : null,
            newVersion: isset($payload['new_version']) && is_string($payload['new_version'])
                ? $payload['new_version']
                : null,
        );
    }

    /**
     * Bump patch version in VERSION / composer.json and prepend CHANGELOG.
     *
     * @return array{previous: string, next: string}
     */
    public function bumpPatchVersion(string $root, ArchiveUpdateSummary $summary): array
    {
        $previous = $this->readVersion($root);
        [$major, $minor, $patch] = array_map('intval', explode('.', $previous) + [0, 0, 0]);
        $next = sprintf('%d.%d.%d', $major, $minor, $patch + 1);

        $versionFile = $root . '/VERSION';

        if (is_file($versionFile) || ! is_file($root . '/composer.json')) {
            file_put_contents($versionFile, $next . "\n");
        }

        $composerFile = $root . '/composer.json';

        if (is_file($composerFile)) {
            /** @var array<string, string|int|bool|array<string, string|int|bool|array<int|string, string|int|bool|null>|null>|null> $composer */
            $composer = json_decode(file_get_contents($composerFile) ?: '{}', true, 512, JSON_THROW_ON_ERROR);
            $composer['version'] = $next;
            file_put_contents(
                $composerFile,
                json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            );
        }

        $this->prependChangelog($root, $next, $summary);

        return ['previous' => $previous, 'next' => $next];
    }

    private function makeProvider(string $key): ProxyProvider
    {
        $class = $this->providerClasses[$key];

        return new $class(
            validator: $this->validator,
            httpOptions: $this->httpOptions,
            http: $this->http,
        );
    }

    private function fakeHttpFromCache(string $directory): void
    {
        $directory = rtrim($directory, '/');
        $responses = [];

        foreach (self::CACHE_FILES as $url => $filename) {
            $path = $directory . '/' . $filename;

            if (! is_file($path)) {
                throw new ArchiveException(sprintf(
                    'Cache file missing for [%s]: %s',
                    $url,
                    $path,
                ));
            }

            $body = file_get_contents($path);

            if ($body === false) {
                throw new ArchiveException(sprintf('Unable to read cache file [%s]', $path));
            }

            $responses[$url] = $this->http->response($body, 200);
        }

        $this->http->fake($responses);
    }

    /**
     * @param  list<string>|null  $onlyProviders
     * @return array<string, array{file: string, sha256: string, ipv4_count: int, ipv6_count: int}>
     */
    private function seedManifestProviders(?array $onlyProviders): array
    {
        if ($onlyProviders === null) {
            return [];
        }

        try {
            $manifest = $this->archives->manifest();
        } catch (ArchiveException) {
            return [];
        }

        $providers = $manifest['providers'] ?? [];

        if (! is_array($providers)) {
            return [];
        }

        $seeded = [];

        foreach ($providers as $key => $meta) {
            if (! is_string($key) || ! is_array($meta)) {
                continue;
            }

            if (! isset($meta['file'], $meta['sha256'], $meta['ipv4_count'], $meta['ipv6_count'])) {
                continue;
            }

            $seeded[$key] = [
                'file' => (string) $meta['file'],
                'sha256' => (string) $meta['sha256'],
                'ipv4_count' => (int) $meta['ipv4_count'],
                'ipv6_count' => (int) $meta['ipv6_count'],
            ];
        }

        return $seeded;
    }

    /**
     * @return array{ipv4: list<string>, ipv6: list<string>}
     */
    private function previousRanges(string $provider): array
    {
        $path = $this->archives->path() . '/' . $provider . '.json';

        if (! is_file($path)) {
            return ['ipv4' => [], 'ipv6' => []];
        }

        try {
            /** @var array{ipv4?: list<string|int>, ipv6?: list<string|int>} $decoded */
            $decoded = json_decode(file_get_contents($path) ?: '{}', true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['ipv4' => [], 'ipv6' => []];
        }

        return [
            'ipv4' => array_values(array_map('strval', $decoded['ipv4'] ?? [])),
            'ipv6' => array_values(array_map('strval', $decoded['ipv6'] ?? [])),
        ];
    }

    /**
     * @param  array{ipv4: list<string>, ipv6: list<string>}  $previous
     */
    private function diff(string $provider, array $previous, ProxyRangeSet $next, bool $success): ProviderArchiveDiff
    {
        return new ProviderArchiveDiff(
            provider: $provider,
            ipv4Added: array_values(array_diff($next->ipv4, $previous['ipv4'])),
            ipv4Removed: array_values(array_diff($previous['ipv4'], $next->ipv4)),
            ipv6Added: array_values(array_diff($next->ipv6, $previous['ipv6'])),
            ipv6Removed: array_values(array_diff($previous['ipv6'], $next->ipv6)),
            ipv4Before: count($previous['ipv4']),
            ipv4After: $next->ipv4Count(),
            ipv6Before: count($previous['ipv6']),
            ipv6After: $next->ipv6Count(),
            success: $success,
        );
    }

    private function readVersion(string $root): string
    {
        $versionFile = $root . '/VERSION';

        if (is_file($versionFile)) {
            return trim((string) file_get_contents($versionFile));
        }

        $composerFile = $root . '/composer.json';

        if (is_file($composerFile)) {
            /** @var array{version?: string} $composer */
            $composer = json_decode(file_get_contents($composerFile) ?: '{}', true, 512, JSON_THROW_ON_ERROR);

            if (isset($composer['version']) && is_string($composer['version'])) {
                return $composer['version'];
            }
        }

        return '0.0.0';
    }

    private function prependChangelog(string $root, string $version, ArchiveUpdateSummary $summary): void
    {
        $path = $root . '/CHANGELOG.md';
        $existing = is_file($path) ? (string) file_get_contents($path) : "# Changelog\n";
        $date = gmdate('Y-m-d');

        $entry = "## {$version} - {$date}\n\n" . $summary->changelogEntry();

        if (str_starts_with($existing, '# Changelog')) {
            $rest = preg_replace('/^# Changelog\s*/', '', $existing, 1) ?? $existing;
            $content = "# Changelog\n\n{$entry}{$rest}";
        } else {
            $content = "# Changelog\n\n{$entry}{$existing}";
        }

        file_put_contents($path, $content);
    }
}
