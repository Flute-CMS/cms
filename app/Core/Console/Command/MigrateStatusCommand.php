<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\MigrationLocator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class MigrateStatusCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('migrate:status')->setDescription(
            'Shows executed/pending state of every migration (core + installed modules).',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        $rows = [];
        $pendingTotal = 0;

        foreach (MigrationLocator::directories() as $label => $directory) {
            try {
                $status = $db->getMigrationsStatus($directory);
            } catch (Throwable $e) {
                // A malformed module migration file must not hide the rest of the status.
                $io->warning("[{$label}] skipped: " . $e->getMessage());

                continue;
            }

            foreach ($status as $migration) {
                if (!$migration['executed']) {
                    $pendingTotal++;
                }

                $rows[] = [
                    $label,
                    $migration['name'],
                    $migration['executed'] ? '<info>executed</info>' : '<comment>pending</comment>',
                ];
            }
        }

        if ($rows === []) {
            $io->writeln('No migrations found.');

            return Command::SUCCESS;
        }

        $io->table(['Source', 'Migration', 'Status'], $rows);

        if ($pendingTotal > 0) {
            $io->warning("{$pendingTotal} pending migration(s). Run `php flute migrate`.");
        } else {
            $io->success('Database is up to date.');
        }

        return Command::SUCCESS;
    }
}
