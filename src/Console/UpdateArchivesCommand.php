<?php

declare(strict_types=1);

namespace Hosni\EdgeTrust\Console;

use Hosni\EdgeTrust\Contracts\ProxyProvider;
use Hosni\EdgeTrust\Data\ArchiveUpdateSummary;
use Hosni\EdgeTrust\Services\ArchiveManager;
use Hosni\EdgeTrust\Services\ArchiveUpdater;
use Hosni\EdgeTrust\Services\IpRangeValidator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_keys;
use function count;
use function implode;
use function is_array;
use function is_string;
use function sprintf;

/**
 * Standalone Symfony Console command used by bin/update-archives.php and CI.
 *
 * Reuses the same provider classes as the Laravel package — no duplicated parsers.
 */
final class UpdateArchivesCommand extends Command
{
    public function __construct(
        private readonly string $root,
    ) {
        parent::__construct('edge-trust:update-archives');
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Fetch official provider IP ranges and regenerate bundled archives.')
            ->addOption('provider', null, InputOption::VALUE_REQUIRED, 'Only update one provider key')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Archive output directory', $this->root . '/resources/proxies')
            ->addOption('from-cache', null, InputOption::VALUE_REQUIRED, 'Directory of pre-downloaded provider payloads')
            ->addOption('allow-partial', null, InputOption::VALUE_NONE, 'Continue when a provider fails (default: all-or-nothing)')
            ->addOption('summary-dir', null, InputOption::VALUE_REQUIRED, 'Write summary.json, commit-message.txt, release-notes.md, changelog-entry.md')
            ->addOption('bump-version', null, InputOption::VALUE_NONE, 'Bump patch version + CHANGELOG when ranges changed (requires --summary-dir)')
            ->addOption('bump-only', null, InputOption::VALUE_NONE, 'Do not fetch; bump version from an existing --summary-dir');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $summaryDir = $input->getOption('summary-dir');
        $summaryDirPath = is_string($summaryDir) && $summaryDir !== '' ? $summaryDir : null;

        $validator = new IpRangeValidator(['reject_non_global' => true]);
        $outputDir = (string) $input->getOption('output');
        $archives = new ArchiveManager($outputDir, $validator, verifyChecksums: false);
        $http = new HttpFactory;

        $updater = new ArchiveUpdater(
            archives: $archives,
            validator: $validator,
            providerClasses: $this->providerClasses(),
            http: $http,
            httpOptions: [
                'timeout' => 60,
                'connect_timeout' => 15,
                'user_agent' => 'hosni/laravel-edge-trust-archive-updater',
                'reject_non_global' => true,
            ],
        );

        if ($input->getOption('bump-only')) {
            return $this->bumpOnly($io, $updater, $summaryDirPath);
        }

        return $this->fetchAndUpdate($input, $io, $updater, $summaryDirPath);
    }

    private function bumpOnly(SymfonyStyle $io, ArchiveUpdater $updater, ?string $summaryDir): int
    {
        if ($summaryDir === null) {
            $io->error('--bump-only requires --summary-dir.');

            return Command::FAILURE;
        }

        $summary = $updater->loadSummary($summaryDir);

        if (! $summary->changed()) {
            $io->success('No IP range membership changes; version left untouched.');
            $updater->writeSummaryDirectory($summaryDir, $summary);

            return Command::SUCCESS;
        }

        $versions = $updater->bumpPatchVersion($this->root, $summary);
        $summary = new ArchiveUpdateSummary(
            generatedAt: $summary->generatedAt,
            providers: $summary->providers,
            failures: $summary->failures,
            previousVersion: $versions['previous'],
            newVersion: $versions['next'],
        );
        $updater->writeSummaryDirectory($summaryDir, $summary);

        $io->success(sprintf('Bumped version %s → %s', $versions['previous'], $versions['next']));

        return Command::SUCCESS;
    }

    private function fetchAndUpdate(
        InputInterface $input,
        SymfonyStyle $io,
        ArchiveUpdater $updater,
        ?string $summaryDir,
    ): int {
        $providerClasses = $this->providerClasses();
        $only = $input->getOption('provider');
        $onlyProviders = is_string($only) && $only !== '' ? [$only] : null;

        if ($onlyProviders !== null && ! isset($providerClasses[$onlyProviders[0]])) {
            $io->error(sprintf(
                'Unknown provider [%s]. Known: %s',
                $onlyProviders[0],
                implode(', ', array_keys($providerClasses)),
            ));

            return Command::FAILURE;
        }

        $fromCache = $input->getOption('from-cache');
        $fromCacheDir = is_string($fromCache) && $fromCache !== '' ? $fromCache : null;
        $allowPartial = (bool) $input->getOption('allow-partial');

        $io->title('EdgeTrust archive update');

        try {
            $summary = $updater->update(
                onlyProviders: $onlyProviders,
                allowPartial: $allowPartial,
                fromCache: $fromCacheDir,
            );
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        foreach ($summary->providers as $diff) {
            if (! $diff->success) {
                $io->writeln(sprintf('<error>✗ %s</error> — %s', $diff->provider, $diff->error ?? 'failed'));

                continue;
            }

            $io->writeln(sprintf(
                '<info>✓</info> %s — ipv4 %d→%d (+%d/-%d), ipv6 %d→%d (+%d/-%d)%s',
                $diff->provider,
                $diff->ipv4Before,
                $diff->ipv4After,
                count($diff->ipv4Added),
                count($diff->ipv4Removed),
                $diff->ipv6Before,
                $diff->ipv6After,
                count($diff->ipv6Added),
                count($diff->ipv6Removed),
                $diff->changed() ? '' : ' (unchanged)',
            ));
        }

        if ($summary->failures !== [] && ! $allowPartial) {
            $io->error('Aborted (all-or-nothing). Re-run with --allow-partial to keep successful providers.');

            return Command::FAILURE;
        }

        if ($input->getOption('bump-version')) {
            if ($summaryDir === null) {
                $io->error('--bump-version requires --summary-dir.');

                return Command::FAILURE;
            }

            if ($summary->changed()) {
                $versions = $updater->bumpPatchVersion($this->root, $summary);
                $summary = new ArchiveUpdateSummary(
                    generatedAt: $summary->generatedAt,
                    providers: $summary->providers,
                    failures: $summary->failures,
                    previousVersion: $versions['previous'],
                    newVersion: $versions['next'],
                );
            }
        }

        if ($summaryDir !== null) {
            $updater->writeSummaryDirectory($summaryDir, $summary);
            $io->writeln(sprintf('Wrote summary artifacts to <comment>%s</comment>', $summaryDir));
        }

        if ($summary->changed()) {
            $io->success(sprintf('Archives updated (%s).', implode(', ', $summary->changedProviders())));
        } else {
            $io->success('No IP range membership changes.');
        }

        return $summary->failures === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return array<string, class-string<ProxyProvider>>
     */
    private function providerClasses(): array
    {
        /** @var array{provider_classes?: array<string, class-string<ProxyProvider>>} $config */
        $config = require $this->root . '/config/edge-trust.php';
        $classes = $config['provider_classes'] ?? [];

        if (! is_array($classes)) {
            return [];
        }

        $resolved = [];

        foreach ($classes as $key => $class) {
            if (is_string($key) && is_string($class)) {
                $resolved[$key] = $class;
            }
        }

        return $resolved;
    }
}
