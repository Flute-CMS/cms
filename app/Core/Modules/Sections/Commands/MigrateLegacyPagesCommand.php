<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Commands;

use Flute\Core\Modules\Sections\Services\LegacyPageMigrationService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * sections:migrate-legacy-pages: converts legacy pages to section pages.
 *
 * Default is dry-run (no writes). `--write` converts and performs cutover
 * (idempotent by legacy_page_id). `--rollback=<legacyId>` restores the legacy
 * route without deleting SectionPage. `--page=<legacyId>` scopes to one page.
 */
// @mago-expect analysis:non-existent-class-like — Symfony Console in vendor; false analyzer index (same as SectionsSeedHomeCommand)
class MigrateLegacyPagesCommand extends Command
{
    // @mago-expect analysis:unused-property — property is read in execute(); "unused" due to unresolved vendor parent Command
    public function __construct(
        private readonly LegacyPageMigrationService $migration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('sections:migrate-legacy-pages')
            ->setDescription(
                'Convert legacy pages to section pages. Dry-run by default; --write performs the cutover, --rollback=<legacyPageId> restores the legacy route.',
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report only, write nothing (default).')
            ->addOption(
                'write',
                null,
                InputOption::VALUE_NONE,
                'Convert + publish + cutover (idempotent by legacy_page_id).',
            )
            ->addOption(
                'rollback',
                null,
                InputOption::VALUE_REQUIRED,
                'Restore the legacy route for the given legacy page id (keeps the SectionPage).',
            )
            ->addOption('page', null, InputOption::VALUE_REQUIRED, 'Scope the run to a single legacy page id.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $rollback = $input->getOption('rollback');
        if (is_string($rollback) && $rollback !== '') {
            $result = $this->migration->rollback((int) $rollback);
            $this->renderRows($io, [$result], 'Rollback');

            return $result['action'] === 'nothing' ? Command::FAILURE : Command::SUCCESS;
        }

        $page = $input->getOption('page');
        $onlyId = is_string($page) && $page !== '' ? (int) $page : null;
        $write = (bool) $input->getOption('write') && !$input->getOption('dry-run');

        $report = $this->migration->migrate($write, $onlyId);
        $this->renderRows($io, $report, $write ? 'Write' : 'Dry-run (no rows written)');

        $failed = 0;
        foreach ($report as $row) {
            if (( $row['action'] ?? '' ) === 'parity_failed') {
                $failed++;
            }
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    // @mago-expect analysis:unused-method — called from execute(); "unused" due to unresolved vendor parent Command
    private function renderRows(SymfonyStyle $io, array $rows, string $title): void
    {
        $io->title($title);

        if ($rows === []) {
            $io->writeln('<comment>No legacy pages found.</comment>');

            return;
        }

        $io->table(['legacy_id', 'route', 'slug', 'action', 'status', 'sections', 'conflicts', 'notes'], array_map(
            static function (array $row): array {
                $notes = [];
                foreach ($row['skipped_widgets'] ?? [] as $skipped) {
                    $notes[] = 'skipped:' . $skipped;
                }
                foreach ($row['missing_widgets'] ?? [] as $missing) {
                    $notes[] = 'missing:' . $missing;
                }

                return [
                    (string) ( $row['legacy_id'] ?? '' ),
                    (string) ( $row['route'] ?? '' ),
                    (string) ( $row['slug'] ?? '' ),
                    (string) ( $row['action'] ?? '' ),
                    (string) ( $row['status'] ?? '' ),
                    (string) ( $row['sections'] ?? '' ),
                    implode(',', $row['conflicts'] ?? []),
                    implode(',', $notes),
                ];
            },
            $rows,
        ));
    }
}
