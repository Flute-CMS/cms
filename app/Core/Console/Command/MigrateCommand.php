<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\MigrationLocator;
use Flute\Core\Database\Seeders\SeederRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class MigrateCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('migrate')
            ->setDescription('Applies pending database migrations (core + installed modules) and syncs seed data.')
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'Only run migrations of this module key')
            ->addOption('no-seed', null, InputOption::VALUE_NONE, 'Skip the idempotent seeders (permissions, roles)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        $directories = MigrationLocator::directories();

        $moduleKey = $input->getOption('module');
        if (is_string($moduleKey) && $moduleKey !== '') {
            if (!isset($directories[$moduleKey])) {
                $io->error("No migration directory found for module '{$moduleKey}'.");

                return Command::FAILURE;
            }

            $directories = [$moduleKey => $directories[$moduleKey]];
        }

        $appliedTotal = 0;
        $failed = [];

        foreach ($directories as $label => $directory) {
            try {
                $applied = $db->runMigrations($directory);
            } catch (Throwable $e) {
                // One broken module migration must not block core schema upgrades.
                $io->error("[{$label}] migration failed: " . $e->getMessage());
                $failed[] = $label;

                continue;
            }

            foreach ($applied as $name) {
                $io->writeln("<info>[{$label}]</info> migrated: {$name}");
            }

            $appliedTotal += count($applied);
        }

        if ($failed !== []) {
            $io->warning("Applied {$appliedTotal} migration(s); failed: " . implode(', ', $failed) . '.');
        } elseif ($appliedTotal === 0) {
            $io->success('Nothing to migrate — database is up to date.');
        } else {
            $io->success("Applied {$appliedTotal} migration(s).");
        }

        if ($appliedTotal > 0 && function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }

        if (!$input->getOption('no-seed')) {
            try {
                app(SeederRunner::class)->run();
                $io->writeln('<info>Seeders synced (permissions, roles).</info>');
            } catch (Throwable $e) {
                $io->error('Seeding failed: ' . $e->getMessage());

                return Command::FAILURE;
            }
        }

        return $failed === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
