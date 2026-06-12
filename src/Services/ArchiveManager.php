<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Services;

use Hosni\EdgeTrust\Data\ProxyRangeSet;
use Hosni\EdgeTrust\Enums\ProxySource;
use Hosni\EdgeTrust\Exceptions\ArchiveException;

final class ArchiveManager
{
    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    public function __construct(
        private readonly string $path,
        private readonly IpRangeValidator $validator,
        private readonly bool $verifyChecksums = true,
    ) {}

    public function path(): string
    {
        return $this->path;
    }

    public function has(string $provider): bool
    {
        $manifest = $this->manifest();

        return isset($manifest['providers'][$provider]);
    }

    /**
     * @return list<string>
     */
    public function providers(): array
    {
        /** @var array<string, mixed> $providers */
        $providers = $this->manifest()['providers'] ?? [];

        return array_values(array_map('strval', array_keys($providers)));
    }

    public function load(string $provider): ?ProxyRangeSet
    {
        $manifest = $this->manifest();
        $meta = $manifest['providers'][$provider] ?? null;

        if (! is_array($meta) || empty($meta['file'])) {
            return null;
        }

        $file = $this->path . '/' . $meta['file'];

        if (! is_file($file)) {
            throw new ArchiveException(sprintf(
                'Bundled archive file missing for provider [%s]: %s',
                $provider,
                $file,
            ));
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw new ArchiveException(sprintf('Unable to read archive [%s]', $file));
        }

        if ($this->verifyChecksums && ! empty($meta['sha256'])) {
            $hash = hash('sha256', $contents);

            if (! hash_equals((string) $meta['sha256'], $hash)) {
                throw new ArchiveException(sprintf(
                    'Checksum mismatch for provider [%s]: expected %s, got %s',
                    $provider,
                    $meta['sha256'],
                    $hash,
                ));
            }
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ArchiveException(
                sprintf('Invalid JSON in archive [%s]: %s', $file, $e->getMessage()),
                previous: $e,
            );
        }

        $this->assertArchiveShape($decoded, $provider);

        $set = ProxyRangeSet::fromArray($decoded, ProxySource::Bundled);

        $validation = $this->validator->validate($set, [
            'reject_non_global' => true,
            'allow_empty' => false,
            'min_prefixes' => 1,
        ]);

        if (! $validation->passed) {
            throw new ArchiveException(sprintf(
                'Bundled archive for [%s] failed validation: %s',
                $provider,
                implode('; ', $validation->errors),
            ));
        }

        return new ProxyRangeSet(
            provider: $set->provider,
            displayName: $set->displayName,
            ipv4: $validation->validIpv4,
            ipv6: $validation->validIpv6,
            source: ProxySource::Bundled,
            fetchedAt: $set->fetchedAt,
            sourceUrls: $set->sourceUrls,
            metadata: array_merge($set->metadata, [
                'archive_file' => $meta['file'],
                'sha256' => $meta['sha256'] ?? null,
            ]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $file = $this->path . '/manifest.json';

        if (! is_file($file)) {
            throw new ArchiveException(sprintf('Archive manifest not found at [%s]', $file));
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw new ArchiveException(sprintf('Unable to read manifest [%s]', $file));
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ArchiveException(
                sprintf('Invalid manifest JSON: %s', $e->getMessage()),
                previous: $e,
            );
        }

        if (! isset($decoded['schema_version'], $decoded['providers']) || ! is_array($decoded['providers'])) {
            throw new ArchiveException('Manifest missing schema_version or providers.');
        }

        return $this->manifest = $decoded;
    }

    /**
     * Write a provider archive and return its metadata for the manifest.
     *
     * @return array{file: string, sha256: string, ipv4_count: int, ipv6_count: int}
     */
    public function write(ProxyRangeSet $ranges): array
    {
        if (! is_dir($this->path) && ! mkdir($this->path, 0755, true) && ! is_dir($this->path)) {
            throw new ArchiveException(sprintf('Unable to create archive directory [%s]', $this->path));
        }

        $file = $ranges->provider . '.json';
        $path = $this->path . '/' . $file;

        $payload = [
            'provider' => $ranges->provider,
            'display_name' => $ranges->displayName,
            'fetched_at' => $ranges->fetchedAt ?? gmdate('c'),
            'source_urls' => $ranges->sourceUrls,
            'ipv4' => $ranges->ipv4,
            'ipv6' => $ranges->ipv6,
            'metadata' => $ranges->metadata,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));

        if (file_put_contents($tmp, $json) === false) {
            throw new ArchiveException(sprintf('Failed writing temporary archive [%s]', $tmp));
        }

        if (! rename($tmp, $path)) {
            @unlink($tmp);

            throw new ArchiveException(sprintf('Failed atomically replacing archive [%s]', $path));
        }

        return [
            'file' => $file,
            'sha256' => hash('sha256', $json),
            'ipv4_count' => $ranges->ipv4Count(),
            'ipv6_count' => $ranges->ipv6Count(),
        ];
    }

    /**
     * @param  array<string, array{file: string, sha256: string, ipv4_count: int, ipv6_count: int}>  $providers
     */
    public function writeManifest(array $providers, ?string $generatedAt = null): void
    {
        $manifest = [
            'schema_version' => 1,
            'generated_at' => $generatedAt ?? gmdate('c'),
            'providers' => $providers,
        ];

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $path = $this->path . '/manifest.json';
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));

        if (file_put_contents($tmp, $json) === false) {
            throw new ArchiveException('Failed writing temporary manifest.');
        }

        if (! rename($tmp, $path)) {
            @unlink($tmp);

            throw new ArchiveException('Failed atomically replacing manifest.');
        }

        $this->manifest = $manifest;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private function assertArchiveShape(array $decoded, string $provider): void
    {
        foreach (['provider', 'display_name', 'ipv4', 'ipv6'] as $key) {
            if (! array_key_exists($key, $decoded)) {
                throw new ArchiveException(sprintf(
                    'Archive for [%s] missing required key [%s]',
                    $provider,
                    $key,
                ));
            }
        }

        if (! is_array($decoded['ipv4']) || ! is_array($decoded['ipv6'])) {
            throw new ArchiveException(sprintf(
                'Archive for [%s] ipv4/ipv6 must be arrays',
                $provider,
            ));
        }
    }
}
