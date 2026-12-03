<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Commands;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\LegacyPageMigrationService;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Content\PageAudit;
use Flute\Core\Modules\Studio\Content\SiteInventory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class AdoptHomeCommand extends Command
{
    public function __construct(
        private readonly SiteInventory $inventory,
        private readonly SectionPageService $pages,
        private readonly LegacyPageMigrationService $migration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('studio:adopt-home')
            ->setDescription(
                'Give the home document the slug "home" and publish it, so "/" is served by Studio. Dry-run by default.',
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the plan and write nothing (default).')
            ->addOption('write', null, InputOption::VALUE_NONE, 'Apply the plan.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Re-publish even when a published home already exists.')
            ->addOption(
                'page',
                null,
                InputOption::VALUE_REQUIRED,
                'Adopt this document id instead of the detected candidate.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $write = (bool) $input->getOption('write') && !$input->getOption('dry-run');
        $force = (bool) $input->getOption('force');

        $io->title($write ? 'Studio: adopt home' : 'Studio: adopt home (dry-run, nothing is written)');

        $documents = $this->inventory->documents();
        $chosen = $this->choose($io, $documents, $input->getOption('page'));
        if ($chosen === null) {
            return Command::FAILURE;
        }

        $owner = PageAudit::publishedHomeOwner($documents, (int) $chosen['id']);
        if ($owner !== null && !$force) {
            $io->error(sprintf(
                'Document %d already holds the published slug "home". Re-run with --force to move the home onto document %d.',
                (int) $owner['id'],
                (int) $chosen['id'],
            ));

            return Command::FAILURE;
        }

        $claim = $this->pendingClaim($documents);
        $this->describe($io, $chosen, $claim);

        if (PageAudit::isAdopted($chosen) && $claim === null && !$force) {
            $io->success('Home is already adopted and published — nothing to do (use --force to re-publish).');

            return Command::SUCCESS;
        }

        if (!$write) {
            $io->writeln('Run again with <info>--write</info> to apply.');

            return Command::SUCCESS;
        }

        return $this->apply($io, (int) $chosen['id'], $claim);
    }

    private function pendingClaim(array $documents): ?int
    {
        $legacy = $this->inventory->legacyPage('/');
        if ($legacy === null || PageAudit::isClaimed($documents, $legacy->id, SectionPage::MIGRATION_CUTOVER)) {
            return null;
        }

        return $legacy->id;
    }

    private function choose(SymfonyStyle $io, array $documents, mixed $pageOption): ?array
    {
        if (is_string($pageOption) && $pageOption !== '') {
            foreach ($documents as $document) {
                if ((int) $document['id'] === (int) $pageOption) {
                    $io->writeln(sprintf('Candidate: document %d (chosen with --page).', (int) $document['id']));

                    return $document;
                }
            }

            $io->error(sprintf('No section page with id %d.', (int) $pageOption));

            return null;
        }

        $candidates = PageAudit::homeCandidates($documents);

        if ($candidates['pages'] === []) {
            $io->error('No section page can be the home: create one in Studio first.');

            return null;
        }

        if (count($candidates['pages']) > 1) {
            $io->error(sprintf(
                '%d documents match "%s" — pick one with --page=<id>.',
                count($candidates['pages']),
                $candidates['reason'],
            ));
            $io->table(['id', 'name', 'slug', 'sections'], array_map(static fn(array $document): array => [
                (string) $document['id'],
                (string) $document['name'],
                (string) ( $document['slug'] ?? '—' ),
                (string) $document['sections'],
            ], $candidates['pages']));

            return null;
        }

        $io->writeln(sprintf(
            'Candidate: document %d (%s).',
            (int) $candidates['pages'][0]['id'],
            $candidates['reason'],
        ));

        return $candidates['pages'][0];
    }

    private function describe(SymfonyStyle $io, array $document, ?int $claim): void
    {
        $io->table(['id', 'name', 'slug now', 'draft slug', 'sections', 'published', 'revision'], [[
            (string) $document['id'],
            (string) $document['name'],
            (string) ( $document['slug'] ?? '—' ),
            (string) ( $document['draft_slug'] ?? '—' ),
            (string) $document['sections'],
            $document['has_published'] === true ? (string) ( $document['published_at'] ?? 'no date' ) : 'no',
            (string) $document['revision'],
        ]]);

        $slug = PageAudit::slugOf($document);
        if ($slug !== null && $slug !== PageAudit::HOME_SLUG) {
            $io->warning(sprintf(
                'Document %d is published at /%s — that address stops working once its slug becomes "home".',
                (int) $document['id'],
                $slug,
            ));
        }

        $steps = [
            'set meta.slug to "home"',
            'copy draft into published',
            'stamp published_at with the current time',
            'bump revision twice (save + publish)',
        ];

        if ($claim !== null) {
            $steps[] = sprintf(
                'take "/" from legacy page %d (cutover), otherwise the legacy page keeps owning the route',
                $claim,
            );
        }

        $io->listing($steps);
    }

    private function apply(SymfonyStyle $io, int $id, ?int $claim): int
    {
        $page = $this->inventory->document($id);
        if (!$page instanceof SectionPage) {
            $io->error(sprintf('Section page %d vanished between plan and write.', $id));

            return Command::FAILURE;
        }

        $document = $page->draft;
        $meta = is_array($document['meta'] ?? null) ? $document['meta'] : [];
        $title = trim((string) ( $meta['title'] ?? '' ));
        $name = trim($page->name) !== '' ? trim($page->name) : ( $title !== '' ? $title : 'Home' );

        $meta['slug'] = PageAudit::HOME_SLUG;
        $meta['title'] = $title !== '' ? $title : $name;
        $document['meta'] = $meta;

        try {
            $revision = $this->pages->saveDraft($page->id, $document, $page->revision, $name);
            $revision = $this->pages->publish($page->id, $revision);
        } catch (\Throwable $e) {
            $io->error(sprintf('Could not adopt document %d: %s', $id, $e->getMessage()));

            return Command::FAILURE;
        }

        if ($claim !== null && !$this->migration->claim($id, $claim)) {
            $io->warning(sprintf(
                'Legacy page %d still owns "/": another document already claims it. Free it with php flute sections:migrate-legacy-pages --rollback=%d.',
                $claim,
                $claim,
            ));
        }

        $io->success(sprintf('Document %d is the home now (slug "home", revision %d). "/" serves it.', $id, $revision));

        return Command::SUCCESS;
    }
}
