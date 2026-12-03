<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Cache\CacheClearer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Exception\IOException;

class CacheClearCommand extends Command
{
    protected function configure()
    {
        $this
            ->setName('cache:clear')
            ->setDescription('Clears application cache (with SWR rotation) and asset caches.')
            ->addOption(
                'full',
                null,
                InputOption::VALUE_NONE,
                'Also clears logs and proxies (may be expensive under load).',
            )
            ->setHelp(
                'Clears Flute cache, templates and translations. Use --full to additionally purge logs and proxies.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            ( new CacheClearer() )->clear((bool) $input->getOption('full'));
        } catch (IOException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success('Flute cache has been deleted successfully.');

        return Command::SUCCESS;
    }
}
