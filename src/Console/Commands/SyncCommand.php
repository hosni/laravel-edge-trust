<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class SyncCommand extends Command
{
    protected $signature = 'edge-trust:sync
                            {--provider= : Sync a single provider key}
                            {--force : Bypass max-change-percent sanity checks}';

    protected $description = 'Fetch and cache trusted proxy IP ranges from enabled providers';

    public function handle(ProxyManager $manager): int
    {
        $provider = $this->option('provider');
        $force = (bool) $this->option('force');

        $keys = is_string($provider) && $provider !== ''
            ? [$provider]
            : $manager->enabledProviders();

        if ($keys === []) {
            $this->warn('No providers enabled.');

            return self::INVALID;
        }

        $failed = 0;
        $skipped = 0;
        $total = count($keys);

        foreach ($keys as $index => $key) {
            $this->comment(sprintf('[%d/%d] Syncing %s…', $index + 1, $total, $key));

            $result = $manager->syncOne($key, $force);
            $label = $result->provider;

            if ($result->skipped) {
                $this->warn("[{$label}] skipped: {$result->message}");
                $skipped++;

                continue;
            }

            if ($result->success) {
                $this->info("[{$label}] {$result->message}");

                continue;
            }

            $this->error("[{$label}] {$result->message}");
            $failed++;
        }

        if ($failed > 0) {
            return self::FAILURE;
        }

        if ($skipped > 0 && $skipped === $total) {
            return self::INVALID;
        }

        $this->info('EdgeTrust sync complete.');

        return self::SUCCESS;
    }
}
