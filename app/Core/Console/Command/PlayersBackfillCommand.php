<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Players\PlayerBackfill;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class PlayersBackfillCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('players:backfill')->setDescription(
            'Creates a Player (+ identity type=user) for every site account that has none. Idempotent.',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $result = app(PlayerBackfill::class)->run(static fn(int $created, int $skipped) => $io->writeln(
                sprintf('<comment>progress:</comment> created=%d skipped=%d', $created, $skipped),
                OutputInterface::VERBOSITY_VERBOSE,
            ));
        } catch (Throwable $e) {
            $io->error('Backfill failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Players backfill: created %d, skipped %d.', $result['created'], $result['skipped']));

        return Command::SUCCESS;
    }
}
