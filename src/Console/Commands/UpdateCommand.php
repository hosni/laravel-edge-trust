<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class UpdateCommand extends Command
{
    protected $signature = 'edge-trust:update
                            {--provider= : Update a single provider}
                            {--force : Bypass max-change-percent sanity checks}';

    protected $description = 'Alias of edge-trust:sync — refresh runtime proxy caches';

    public function handle(ProxyManager $manager): int
    {
        return $this->call('edge-trust:sync', [
            '--provider' => $this->option('provider'),
            '--force' => $this->option('force'),
        ]);
    }
}
