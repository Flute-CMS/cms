<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class I18nSyncCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('i18n:sync')->setDescription(
            'Downloads approved community translations for the site languages.',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sync = app(CommunityTranslationSync::class);

        if (!$sync->enabled()) {
            $io->info('Community translations are disabled (lang.community_sync).');

            return Command::SUCCESS;
        }

        $result = $sync->run();

        if (!( $result['ok'] ?? false )) {
            $io->warning('The sync failed; the previous files are kept.');

            return Command::SUCCESS;
        }

        $io->success(sprintf(
            'Community translations updated for %d languages (%d strings).',
            $result['locales'],
            $result['strings'],
        ));

        return Command::SUCCESS;
    }
}
