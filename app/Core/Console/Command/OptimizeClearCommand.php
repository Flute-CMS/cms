<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Optimize\OptimizeService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class OptimizeClearCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('optimize:clear')
            ->setDescription('Remove precompiled production artifacts.')
            ->setHelp('Forces runtime compilation/scanning until optimize runs again.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $basePath = defined('BASE_PATH') ? BASE_PATH : getcwd() . DIRECTORY_SEPARATOR;

        ( new OptimizeService($basePath) )->clear();

        $io->success('Compiled artifacts removed.');

        return Command::SUCCESS;
    }
}
