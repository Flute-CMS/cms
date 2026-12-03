<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Commands;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Services\LegacyPageMigrationService;
use Flute\Core\Modules\Studio\Content\SiteInventory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class AdoptPageCommand extends Command
{
    public function __construct(
        private readonly SiteInventory $inventory,
        private readonly LegacyPageMigrationService $migration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('studio:adopt-page')
            ->setDescription('Turn one legacy page into a published Studio document. Dry-run by default.')
            ->addArgument('page', InputArgument::REQUIRED, 'Legacy page id, route (/rules) or slug (rules).')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the plan and write nothing (default).')
            ->addOption(
                'write',
                null,
                InputOption::VALUE_NONE,
                'Convert, publish and cut the route over to the document.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $write = (bool) $input->getOption('write') && !$input->getOption('dry-run');
        $target = (string) $input->getArgument('page');

        $io->title($write ? 'Studio: adopt page' : 'Studio: adopt page (dry-run, nothing is written)');

        $page = $this->inventory->legacyPage($target);
        if ($page === null) {
            $io->error(sprintf('No legacy page matches "%s". Run php flute studio:doctor to see the list.', $target));

            return Command::FAILURE;
        }

        $io->writeln(sprintf('Legacy page %d — <info>%s</info> (%s)', $page->id, $page->route, $page->title));

        $report = $this->migration->migrate($write, $page->id);
        if ($report === []) {
            $io->error(sprintf('Legacy page %d disappeared while reading it.', $page->id));

            return Command::FAILURE;
        }

        $row = $report[0];
        $this->render($io, $row);

        $conflicts = is_array($row['conflicts'] ?? null) ? $row['conflicts'] : [];
        if ($conflicts !== []) {
            $io->error('Not adopted: ' . implode(', ', array_map('strval', $conflicts)));

            return Command::FAILURE;
        }

        if ((string) ( $row['status'] ?? '' ) === SectionPage::MIGRATION_CUTOVER) {
            $io->success(sprintf(
                'Legacy page %d is already a published document (%s). Nothing to do.',
                $page->id,
                (string) ( $row['section_page_id'] ?? '' ),
            ));

            return Command::SUCCESS;
        }

        $sections = (int) ( $row['sections'] ?? 0 );
        if ($sections > DocumentNormalizer::MAX_SECTIONS) {
            $io->error(sprintf(
                'The page carries %d blocks and a document holds at most %d sections: the write would be rejected. Trim the legacy page first.',
                $sections,
                DocumentNormalizer::MAX_SECTIONS,
            ));

            return Command::FAILURE;
        }

        if (!$write) {
            $io->writeln('Run again with <info>--write</info> to apply.');

            return Command::SUCCESS;
        }

        $io->success(sprintf(
            'Legacy page %d is a Studio document now (%s). Open /%s and edit it with ?studio=1.',
            $page->id,
            (string) ( $row['action'] ?? '' ),
            (string) ( $row['slug'] ?? '' ),
        ));

        return Command::SUCCESS;
    }

    private function render(SymfonyStyle $io, array $row): void
    {
        $notes = [];
        foreach ($row['skipped_widgets'] ?? [] as $skipped) {
            $notes[] = 'skipped:' . (string) $skipped;
        }
        foreach ($row['missing_widgets'] ?? [] as $missing) {
            $notes[] = 'missing:' . (string) $missing;
        }

        $io->table(['legacy id', 'route', 'slug', 'action', 'state', 'document', 'sections', 'notes'], [[
            (string) ( $row['legacy_id'] ?? '' ),
            (string) ( $row['route'] ?? '' ),
            (string) ( $row['slug'] ?? '' ),
            (string) ( $row['action'] ?? '' ),
            (string) ( $row['status'] ?? '' ),
            (string) ( $row['section_page_id'] ?? '—' ),
            (string) ( $row['sections'] ?? 0 ),
            implode(', ', $notes),
        ]]);
    }
}
