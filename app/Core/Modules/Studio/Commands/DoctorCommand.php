<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Commands;

use Flute\Core\Modules\Studio\Content\PageAudit;
use Flute\Core\Modules\Studio\Content\SiteInventory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class DoctorCommand extends Command
{
    public function __construct(
        private readonly SiteInventory $inventory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('studio:doctor')
            ->setDescription('Show which pages Studio actually renders and why the others do not.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Accepted and ignored: studio:doctor never writes.')
            ->addOption('problems', null, InputOption::VALUE_NONE, 'Print only the pages that do not render.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $documents = $this->inventory->documents();
        $legacy = $this->inventory->legacyPages();
        $rows = PageAudit::rows(
            $documents,
            $legacy,
            $this->inventory->shadowedSlugs($documents),
            $this->inventory->resolved(),
        );
        $problems = PageAudit::problems($rows);

        $io->title('Studio doctor');

        if (!$input->getOption('problems')) {
            $io->table(['kind', 'page', 'slug', 'document', 'sections', 'published', 'renders as document'], array_map(
                static fn(array $row): array => [
                    $row['kind'],
                    $row['page'],
                    $row['slug'],
                    $row['document'],
                    $row['sections'],
                    $row['published'],
                    $row['serves'],
                ],
                $rows,
            ));
        }

        $serving = 0;
        foreach ($rows as $row) {
            if ($row['serves'] === 'yes') {
                $serving++;
            }
        }
        $io->writeln(sprintf('%d of %d rows render as a Studio document.', $serving, count($rows)));

        if ($problems === []) {
            $io->success('Every page renders as a document.');

            return Command::SUCCESS;
        }

        $io->section('Problems');
        foreach ($problems as $problem) {
            $io->writeln(sprintf('<comment>%s</comment>  [%s]', $problem['page'], $problem['issue']));
            $io->writeln('  ' . $problem['hint']);
        }

        return Command::SUCCESS;
    }
}
