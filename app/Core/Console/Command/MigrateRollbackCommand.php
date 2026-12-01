<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\MigrationLocator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class MigrateRollbackCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('migrate:rollback')
            ->setDescription('Rolls back the last executed migration(s).')
            ->addOption('steps', null, InputOption::VALUE_REQUIRED, 'How many migrations to roll back', '1')
            ->addOption(
                'module',
                null,
                InputOption::VALUE_REQUIRED,
                'Roll back this module\'s migrations instead of core',
            )
            ->addOption('force', null, InputOption::VALUE_NONE, 'Skip the confirmation prompt');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $steps = max(1, (int) $input->getOption('steps'));

        $directories = MigrationLocator::directories();
        $moduleKey = $input->getOption('module');
        $label = MigrationLocator::CORE_LABEL;

        if (is_string($moduleKey) && $moduleKey !== '') {
            if (!isset($directories[$moduleKey])) {
                $io->error("No migration directory found for module '{$moduleKey}'.");

                return Command::FAILURE;
            }

            $label = $moduleKey;
        }

        $directory = $directories[$label];

        if (
            !$input->getOption('force')
            && !$io->confirm(
                "Roll back {$steps} migration(s) from [{$label}]? This changes the database schema.",
                false,
            )
        ) {
            $io->writeln('Aborted.');

            return Command::SUCCESS;
        }

        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        try {
            $rolledBack = $db->rollbackMigrations($directory, $steps);
        } catch (Throwable $e) {
            $io->error('Rollback failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        if ($rolledBack === []) {
            $io->writeln('Nothing to roll back.');

            return Command::SUCCESS;
        }

        foreach ($rolledBack as $name) {
            $io->writeln("<info>[{$label}]</info> rolled back: {$name}");
        }

        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }

        $io->success('Rollback complete.');

        return Command::SUCCESS;
    }
}
