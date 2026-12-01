<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Commands;

use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorPack;
use Flute\Core\Modules\Studio\Decor\DecorRegistry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class CheckPackCommand extends Command
{
    public function __construct(
        private readonly DecorRegistry $registry,
        private readonly DecorInstaller $installer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('studio:check-pack')
            ->setDescription('Validate a Studio decor pack against the contract whitelist.')
            ->addArgument('pack', InputArgument::OPTIONAL, 'Pack key or folder name; omit to check every pack.')
            ->addOption('install', null, InputOption::VALUE_NONE, 'Publish assets and fonts when the pack passes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getArgument('pack');
        $packs = is_string($name) && $name !== '' ? $this->one($io, $name) : array_values($this->registry->all());

        if ($packs === []) {
            return Command::FAILURE;
        }

        $failed = 0;

        foreach ($packs as $pack) {
            $report = (bool) $input->getOption('install')
                ? $this->installer->install($pack)
                : $this->installer->check($pack);

            $this->report($io, $report);
            $failed += (int) ( $report['status'] === DecorInstaller::STATUS_FAIL );
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private function one(SymfonyStyle $io, string $name): array
    {
        $pack = $this->registry->inspect($name);

        if ($pack === null) {
            $io->error(sprintf('No decor pack named "%s". Known packs: %s.', $name, $this->known()));

            return [];
        }

        return [$pack];
    }

    private function known(): string
    {
        $names = $this->registry->names();

        return $names === [] ? 'none' : implode(', ', $names);
    }

    private function report(SymfonyStyle $io, array $report): void
    {
        $io->section(sprintf('%s@%s (%s)', $report['key'], $report['version'], $report['source']));
        $io->text('manifest: ' . $report['directory'] . '/' . DecorPack::MANIFEST);
        $io->text('contract: ' . $report['contract']);

        $this->table($io, 'Skin tokens', $report['skin']);
        $this->table($io, 'Decor tokens', $report['decor']);

        if ($report['fonts'] !== []) {
            $io->text(
                'fonts: '
                    . implode(', ', array_map(
                        static fn(array $font): string => $font['family'] . ' (' . implode(', ', $font['files']) . ')',
                        $report['fonts'],
                    )),
            );
        }

        if ($report['icons'] !== []) {
            $io->text(sprintf('icons: %d found', count($report['icons'])));
        }

        if (isset($report['published'])) {
            $io->text(sprintf('published: %d asset(s)', (int) $report['published']));
        }

        $this->list($io, 'Dropped (outside the whitelist)', $report['dropped']);
        $this->list($io, 'Errors', $report['errors']);

        $this->verdict($io, (string) $report['status']);
    }

    private function table(SymfonyStyle $io, string $title, array $values): void
    {
        if ($values === []) {
            return;
        }

        $rows = [];

        foreach ($values as $key => $value) {
            $rows[] = [(string) $key, is_array($value) ? (string) json_encode($value) : (string) $value];
        }

        $io->text($title . ':');
        $io->table(['token', 'value'], $rows);
    }

    private function list(SymfonyStyle $io, string $title, array $entries): void
    {
        if ($entries === []) {
            return;
        }

        $rows = [];

        foreach ($entries as $entry) {
            $rows[] = [
                (string) ( $entry['key'] ?? $entry['value'] ?? '' ),
                (string) ( $entry['reason'] ?? '' ),
                (string) ( $entry['note'] ?? '' ),
            ];
        }

        $io->text($title . ':');
        $io->table(['what', 'reason', 'note'], $rows);
    }

    private function verdict(SymfonyStyle $io, string $status): void
    {
        if ($status === DecorInstaller::STATUS_FAIL) {
            $io->error('fail — the pack is not installed.');

            return;
        }

        if ($status === DecorInstaller::STATUS_DEGRADED) {
            $io->warning('degraded — the pack installs without the entries listed above.');

            return;
        }

        $io->success('ok');
    }
}
