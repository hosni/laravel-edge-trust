<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console\Commands;

use Hosni\EdgeTrust\Services\ProxyManager;
use Illuminate\Console\Command;

class ProvidersCommand extends Command
{
    protected $signature = 'edge-trust:providers';

    protected $description = 'List registered EdgeTrust proxy providers';

    public function handle(ProxyManager $manager): int
    {
        $configured = config('edge-trust.providers', []);
        $enabled = is_array($configured) && $configured !== []
            ? array_map('strval', $configured)
            : $manager->providerNames();

        $rows = [];

        foreach ($manager->registeredProviders() as $name => $class) {
            try {
                $instance = $manager->makeProvider($name);
                $display = $instance->displayName();
                $urls = implode("\n", $instance->sourceUrls());
            } catch (\Throwable $e) {
                $display = $name;
                $urls = $e->getMessage();
            }

            $rows[] = [
                $name,
                $display,
                in_array($name, $enabled, true) ? 'yes' : 'no',
                class_basename($class),
                $urls,
            ];
        }

        $this->table(['Key', 'Display Name', 'Enabled', 'Class', 'Source URLs'], $rows);

        return self::SUCCESS;
    }
}
