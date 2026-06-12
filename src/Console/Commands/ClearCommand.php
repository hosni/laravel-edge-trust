<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class ClearCommand extends Command
{
    protected $signature = 'edge-trust:clear
                            {--provider= : Clear cache for a single provider}
                            {--force : Do not ask for confirmation}';

    protected $description = 'Clear runtime / last-known-good proxy caches';

    public function handle(ProxyManager $manager): int
    {
        $provider = $this->option('provider');
        $providerKey = is_string($provider) && $provider !== '' ? $provider : null;

        if (! $this->option('force')) {
            $target = $providerKey !== null ? "provider [{$providerKey}]" : 'all providers';

            if (! $this->confirm("Clear EdgeTrust runtime cache for {$target}?")) {
                $this->warn('Cancelled.');

                return self::SUCCESS;
            }
        }

        $manager->clear($providerKey);
        $this->info('EdgeTrust cache cleared.');

        return self::SUCCESS;
    }
}
