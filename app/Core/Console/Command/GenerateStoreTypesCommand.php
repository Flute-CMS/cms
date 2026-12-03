<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Store\StoreTypeGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Emits types/flute-stores.d.ts from the PHP StoreSchema classes; dev-time only, nothing ships to the browser.
 */
final class GenerateStoreTypesCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('generate:store-types')
            ->setDescription('Generate TypeScript declarations for FluteStore from PHP store schemas')
            ->setHelp('Reflects Flute\\Core\\Store\\Schemas\\* into types/flute-stores.d.ts.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $basePath = defined('BASE_PATH') ? BASE_PATH : app()->getBasePath() . DIRECTORY_SEPARATOR;
            $result = ( new StoreTypeGenerator($basePath) )->generate();

            $output->writeln(sprintf(
                '<info>Generated %d store type(s) -> %s</info>',
                $result['count'],
                $result['path'],
            ));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('<error>Failed to generate store types: ' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
    }
}
