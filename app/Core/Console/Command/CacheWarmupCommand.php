<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Services\CacheWarmupService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class CacheWarmupCommand extends Command
{
    public function __construct(
        private CacheWarmupService $warmupService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('cache:warmup')->setDescription('Warms up caches (modules, routes, ORM schema) for CRON mode');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->writeln('<info>Warming up caches...</info>');

        $this->warmupService->warmup();

        $io->success('Warmup completed.');

        return Command::SUCCESS;
    }
}
