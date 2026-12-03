<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\Seeders\SeederRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class SeedCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('db:seed')->setDescription(
            'Runs the idempotent core seeders (permission catalog, default roles).',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $ran = app(SeederRunner::class)->run();
        } catch (Throwable $e) {
            $io->error('Seeding failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        foreach ($ran as $seeder) {
            $io->writeln('<info>seeded:</info> ' . $seeder);
        }

        $io->success('Seeding complete.');

        return Command::SUCCESS;
    }
}
