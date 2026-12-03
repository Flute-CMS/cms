<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Core\Database\Seeders\Contracts\DemoDataSeeder;
use Flute\Core\Database\Seeders\DemoContext;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class DemoSeedCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('demo:seed')
            ->setDescription('Fills the site and every active extension with sample data for development.')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Comma-separated module keys to seed');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!is_development()) {
            $io->error('Sample data is only for development sites. Turn on development mode to add it.');

            return Command::FAILURE;
        }

        $only = array_filter(array_map('trim', explode(',', strtolower((string) $input->getOption('only')))));
        $demo = new DemoContext();
        $io->writeln('<info>players:</info> ' . count($demo->players()));

        $failed = false;
        foreach (app(SurfaceRegistry::class)->providersAs(SurfaceKeys::DEMO_DATA, DemoDataSeeder::class) as $seeder) {
            $owner = SettingsPlacement::ownerOf($seeder) ?: 'core';
            if ($only !== [] && !in_array(strtolower($owner), $only, true)) {
                continue;
            }

            try {
                $io->writeln('<info>' . $owner . ':</info> ' . $seeder->seed($demo));
            } catch (Throwable $e) {
                $failed = true;
                $io->writeln(
                    '<error>'
                    . $owner
                    . ':</error> '
                    . $e->getMessage()
                    . ' ('
                    . basename($e->getFile())
                    . ':'
                    . $e->getLine()
                    . ')',
                );
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
