<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class ValidateCommand extends Command
{
    protected $signature = 'edge-trust:validate
                            {--provider= : Validate a single provider}
                            {--json : Output as JSON}';

    protected $description = 'Validate currently resolved proxy IP ranges';

    public function handle(ProxyManager $manager): int
    {
        $provider = $this->option('provider');
        $result = $manager->validate(is_string($provider) && $provider !== '' ? $provider : null);

        if ($this->option('json')) {
            $this->line(json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

            return $result->passed ? self::SUCCESS : self::FAILURE;
        }

        $this->info(sprintf(
            'Valid prefixes: %d (IPv4: %d, IPv6: %d)',
            $result->validCount(),
            count($result->validIpv4),
            count($result->validIpv6),
        ));

        foreach ($result->warnings as $warning) {
            $this->warn($warning);
        }

        foreach ($result->errors as $error) {
            $this->error($error);
        }

        if (! $result->passed) {
            $this->error('Validation failed.');

            return self::FAILURE;
        }

        $this->info('Validation passed.');

        return self::SUCCESS;
    }
}
