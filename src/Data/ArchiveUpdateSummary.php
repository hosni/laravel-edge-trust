<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Data;

use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function implode;
use function sprintf;

final class ArchiveUpdateSummary
{
    /**
     * @param  list<ProviderArchiveDiff>  $providers
     * @param  list<string>  $failures
     */
    public function __construct(
        public readonly string $generatedAt,
        public readonly array $providers,
        public readonly array $failures = [],
        public readonly ?string $previousVersion = null,
        public readonly ?string $newVersion = null,
    ) {}

    public function changed(): bool
    {
        foreach ($this->providers as $diff) {
            if ($diff->success && $diff->changed()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function changedProviders(): array
    {
        return array_values(array_map(
            static fn (ProviderArchiveDiff $diff): string => $diff->provider,
            array_filter(
                $this->providers,
                static fn (ProviderArchiveDiff $diff): bool => $diff->success && $diff->changed(),
            ),
        ));
    }

    public function commitMessage(): string
    {
        $changed = $this->changedProviders();

        if ($changed === []) {
            return 'chore(proxies): no IP archive changes';
        }

        $version = $this->newVersion !== null ? " for v{$this->newVersion}" : '';

        return sprintf(
            'chore(proxies): refresh %s%s',
            implode(', ', $changed),
            $version,
        );
    }

    public function changelogEntry(): string
    {
        $lines = [
            '### Changed',
            '',
            '- Refresh bundled proxy IP archives from official provider sources.',
            '',
        ];

        $any = false;

        foreach ($this->providers as $diff) {
            if (! $diff->success || ! $diff->changed()) {
                continue;
            }

            $any = true;
            $lines[] = sprintf(
                '- `%s`: IPv4 +%d/-%d (%d → %d), IPv6 +%d/-%d (%d → %d)',
                $diff->provider,
                count($diff->ipv4Added),
                count($diff->ipv4Removed),
                $diff->ipv4Before,
                $diff->ipv4After,
                count($diff->ipv6Added),
                count($diff->ipv6Removed),
                $diff->ipv6Before,
                $diff->ipv6After,
            );
        }

        if (! $any) {
            $lines[] = '- No per-provider CIDR membership changes detected.';
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    public function releaseNotes(): string
    {
        $lines = [
            '## Proxy archive refresh',
            '',
            'Automated update of bundled CDN / edge IP ranges from official sources.',
            '',
        ];

        if ($this->previousVersion !== null || $this->newVersion !== null) {
            $lines[] = sprintf('- Previous version: `%s`', $this->previousVersion !== null ? 'v' . $this->previousVersion : 'n/a');
            $lines[] = sprintf('- New version: `%s`', $this->newVersion !== null ? 'v' . $this->newVersion : 'n/a');
            $lines[] = '';
        }

        $lines[] = '### Per-provider changes';
        $lines[] = '';

        $any = false;

        foreach ($this->providers as $diff) {
            if (! $diff->success || ! $diff->changed()) {
                continue;
            }

            $any = true;
            $lines[] = "#### {$diff->provider}";
            $lines[] = '';
            $lines[] = sprintf(
                'IPv4 +%d/-%d (%d → %d), IPv6 +%d/-%d (%d → %d)',
                count($diff->ipv4Added),
                count($diff->ipv4Removed),
                $diff->ipv4Before,
                $diff->ipv4After,
                count($diff->ipv6Added),
                count($diff->ipv6Removed),
                $diff->ipv6Before,
                $diff->ipv6After,
            );
            $lines[] = '';

            $lines = array_merge($lines, $this->cidrSection('Added IPv4', $diff->ipv4Added));
            $lines = array_merge($lines, $this->cidrSection('Removed IPv4', $diff->ipv4Removed));
            $lines = array_merge($lines, $this->cidrSection('Added IPv6', $diff->ipv6Added));
            $lines = array_merge($lines, $this->cidrSection('Removed IPv6', $diff->ipv6Removed));
        }

        if (! $any) {
            $lines[] = 'No per-provider CIDR membership changes detected.';
            $lines[] = '';
        }

        $lines[] = 'See CHANGELOG.md for details.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @return array{
     *     generated_at: string,
     *     changed: bool,
     *     previous_version: string|null,
     *     new_version: string|null,
     *     changed_providers: list<string>,
     *     failures: list<string>,
     *     providers: array<string, array{
     *         provider: string,
     *         success: bool,
     *         error: string|null,
     *         changed: bool,
     *         ipv4: array{added: list<string>, removed: list<string>, before: int, after: int},
     *         ipv6: array{added: list<string>, removed: list<string>, before: int, after: int}
     *     }>
     * }
     */
    public function toArray(): array
    {
        $providers = [];

        foreach ($this->providers as $diff) {
            $providers[$diff->provider] = $diff->toArray();
        }

        return [
            'generated_at' => $this->generatedAt,
            'changed' => $this->changed(),
            'previous_version' => $this->previousVersion,
            'new_version' => $this->newVersion,
            'changed_providers' => $this->changedProviders(),
            'failures' => $this->failures,
            'providers' => $providers,
        ];
    }

    /**
     * @param  list<string>  $cidrs
     * @return list<string>
     */
    private function cidrSection(string $title, array $cidrs): array
    {
        if ($cidrs === []) {
            return [];
        }

        $lines = [$title . ':'];

        foreach ($cidrs as $cidr) {
            $lines[] = "- `{$cidr}`";
        }

        $lines[] = '';

        return $lines;
    }
}
