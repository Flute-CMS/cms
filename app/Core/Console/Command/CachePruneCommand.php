<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Cache\OrphanSweeper;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class CachePruneCommand extends Command
{
    private CacheInterface $cacheDriver;

    public function __construct(CacheInterface $cacheDriver)
    {
        parent::__construct();
        $this->cacheDriver = $cacheDriver;
    }

    protected function configure(): void
    {
        $this
            ->setName('cache:prune')
            ->setDescription('Prunes expired cache entries from both main and stale caches.')
            ->addOption('lock-age', null, InputOption::VALUE_REQUIRED, 'Max age of lock files in seconds', '3600')
            ->addOption('sweep-orphans', null, InputOption::VALUE_NONE, 'Also sweep orphan temp directories');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lockAge = (int) $input->getOption('lock-age');

        $result = 0;
        if ($this->cacheDriver instanceof AbstractCacheDriver) {
            $result = $this->cacheDriver->prune($lockAge);
        }
        $io->text("Pruned adapters/locks: {$result}");

        if ($input->getOption('sweep-orphans')) {
            $swept = 0;
            foreach (\Flute\Core\Cache\CacheArtifacts::orphanSweepDirs() as $dir) {
                $swept += OrphanSweeper::sweep($dir, 60);
            }
            $io->text("Swept orphan directories: {$swept}");
        }

        $epochCleaned = $this->cleanOldEpochDirs();
        if ($epochCleaned > 0) {
            $io->text("Removed old epoch namespace dirs: {$epochCleaned}");
        }

        // Parsed trees of the previous SCSS compiler: nothing reads or trims them any more.
        $this->removeTree(storage_path('app/cache/scss-ast'));

        $maintenance = \Flute\Core\Cache\CacheMaintenance::run(300000);
        \Flute\Core\Cache\CacheMaintenance::stamp();
        $io->text(sprintf(
            'Maintenance: %d files removed, %.1f MB freed%s',
            $maintenance['deleted_files'],
            $maintenance['freed_bytes'] / 1048576,
            $maintenance['completed'] ? '' : ' (time budget hit, run again to continue)',
        ));

        $io->success('Cache prune complete.');

        return Command::SUCCESS;
    }

    private function cleanOldEpochDirs(): int
    {
        $epochFile = cache_epoch_path();
        $content = @file_get_contents($epochFile);
        $currentEpoch = is_string($content) && $content !== '' ? (int) trim($content) : 0;

        $removed = 0;

        foreach ([storage_path('app/cache'), storage_path('app/cache_stale')] as $cacheDir) {
            if (!is_dir($cacheDir)) {
                continue;
            }

            $dh = @opendir($cacheDir);
            if ($dh === false) {
                continue;
            }

            while (( $entry = readdir($dh) ) !== false) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $cacheDir . DIRECTORY_SEPARATOR . $entry;
                if (!is_dir($path)) {
                    continue;
                }

                if (!preg_match('/^(.+\.)?e(\d+)$/', $entry, $m)) {
                    continue;
                }

                $epoch = (int) $m[2];
                if ($epoch < $currentEpoch) {
                    $this->removeTree($path);
                    $removed++;
                }
            }

            closedir($dh);
        }

        return $removed;
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        $dh = @opendir($path);
        if ($dh === false) {
            return;
        }

        while (( $entry = readdir($dh) ) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
        closedir($dh);
        @rmdir($path);
    }
}
