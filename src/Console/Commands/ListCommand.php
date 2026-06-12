<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class ListCommand extends Command
{
    protected $signature = 'edge-trust:list
                            {--provider= : List ranges for a single provider}
                            {--json : Output as JSON}';

    protected $description = 'List resolved trusted proxy CIDR ranges';

    public function handle(ProxyManager $manager): int
    {
        $provider = $this->option('provider');
        $providerKey = is_string($provider) && $provider !== '' ? $provider : null;

        if ($providerKey !== null) {
            $set = $manager->get($providerKey);

            if ($set === null) {
                $this->error("No ranges available for provider [{$providerKey}].");

                return self::FAILURE;
            }

            if ($this->option('json')) {
                $this->line(json_encode($set->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

                return self::SUCCESS;
            }

            $this->info($set->displayName . ' (' . $set->source->value . ')');
            $this->line('IPv4:');
            foreach ($set->ipv4 as $cidr) {
                $this->line('  ' . $cidr);
            }
            $this->line('IPv6:');
            foreach ($set->ipv6 as $cidr) {
                $this->line('  ' . $cidr);
            }

            return self::SUCCESS;
        }

        $proxies = $manager->proxies();

        if ($this->option('json')) {
            $this->line(json_encode([
                'count' => count($proxies),
                'proxies' => $proxies,
                'by_provider' => array_map(
                    static fn ($set) => $set->toArray(),
                    $manager->ranges(),
                ),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

            return self::SUCCESS;
        }

        $this->info(sprintf('Resolved %d trusted proxy ranges:', count($proxies)));

        foreach ($proxies as $cidr) {
            $this->line($cidr);
        }

        return self::SUCCESS;
    }
}
