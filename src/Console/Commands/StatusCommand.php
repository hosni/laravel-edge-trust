<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class StatusCommand extends Command
{
    protected $signature = 'edge-trust:status
                            {--provider= : Show status for a single provider}
                            {--json : Output as JSON}';

    protected $description = 'Show EdgeTrust mode, cache/archive status, and proxy counts';

    public function handle(ProxyManager $manager): int
    {
        $status = $manager->status();
        $providerFilter = $this->option('provider');

        if ($providerFilter) {
            $status['providers'] = array_filter(
                $status['providers'],
                static fn (array $_, string $key): bool => $key === $providerFilter,
                ARRAY_FILTER_USE_BOTH,
            );
        }

        if ($this->option('json')) {
            $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

            return self::SUCCESS;
        }

        $this->info('Mode: ' . $status['mode'] . ' (' . $status['mode_label'] . ')');
        $this->info('Total trusted proxies: ' . $status['total_proxies']);
        $this->info('Archives generated at: ' . ($status['archives']['generated_at'] ?? 'n/a'));

        $rows = [];

        foreach ($status['providers'] as $name => $info) {
            $rows[] = [
                $name,
                $info['display_name'],
                $info['available'] ? 'yes' : 'no',
                $info['source'] ?? '-',
                $info['ipv4_count'],
                $info['ipv6_count'],
                $info['fetched_at'] ?? '-',
            ];
        }

        $this->table(
            ['Provider', 'Name', 'Available', 'Source', 'IPv4', 'IPv6', 'Fetched At'],
            $rows,
        );

        return self::SUCCESS;
    }
}
