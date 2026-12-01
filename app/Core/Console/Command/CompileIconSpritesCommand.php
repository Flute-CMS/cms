<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Optimize\CompiledPaths;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class CompileIconSpritesCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('icons:compile')
            ->setDescription('Compiles SVG icons into indexed binary map files.')
            ->addOption('cleanup', null, InputOption::VALUE_NONE, 'Remove original SVG files after compilation.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be done without writing files.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $cleanup = (bool) $input->getOption('cleanup');
        $dryRun = (bool) $input->getOption('dry-run');

        $iconsDir = storage_path('app/icons');
        $spritesDir = $iconsDir . DIRECTORY_SEPARATOR . 'sprites';

        if (!is_dir($iconsDir)) {
            $io->error('Icons directory not found: ' . $iconsDir);

            return Command::FAILURE;
        }

        if (!$dryRun && !is_dir($spritesDir)) {
            @mkdir($spritesDir, 0o775, true);
        }

        $totalFiles = 0;
        $totalMaps = 0;

        foreach (glob($iconsDir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $packageDir) {
            $package = basename($packageDir);

            if ($package === 'sprites') {
                continue;
            }

            $flatFiles = glob($packageDir . DIRECTORY_SEPARATOR . '*.svg');
            $subDirs = glob($packageDir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [];

            if (!empty($flatFiles)) {
                $compiled = $this->compileDirectory($flatFiles, $spritesDir, $package, $dryRun);
                if ($compiled !== []) {
                    $totalFiles += count($compiled);
                    $totalMaps++;
                    $io->text("  {$package}: " . count($compiled) . ' icons');
                    if ($cleanup && !$dryRun) {
                        $this->removeFiles($compiled);
                    }
                }
            }

            foreach ($subDirs as $categoryDir) {
                $category = basename($categoryDir);
                $mapName = $package . '-' . $category;
                $files = glob($categoryDir . DIRECTORY_SEPARATOR . '*.svg');

                if (empty($files)) {
                    continue;
                }

                $compiled = $this->compileDirectory($files, $spritesDir, $mapName, $dryRun);
                if ($compiled !== []) {
                    $totalFiles += count($compiled);
                    $totalMaps++;
                    $io->text("  {$package}/{$category}: " . count($compiled) . ' icons');
                    if ($cleanup && !$dryRun) {
                        $this->removeFiles($compiled);
                    }
                }
            }

            if ($cleanup && !$dryRun) {
                $this->removeEmptyDirs($packageDir);
            }
        }

        if ($dryRun) {
            $io->note("Dry run: would compile {$totalFiles} icons into {$totalMaps} indexed maps.");
        } else {
            $io->success("Compiled {$totalFiles} icons into {$totalMaps} indexed maps.");
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $files
     * @return list<string> the files now held by the map; a skipped file must survive --cleanup
     */
    private function compileDirectory(array $files, string $spritesDir, string $mapName, bool $dryRun): array
    {
        if ($dryRun) {
            return $files;
        }

        $index = [];
        $compiled = [];
        $dataChunks = [];
        $offset = 0;

        foreach ($files as $file) {
            $svg = @file_get_contents($file);
            if (empty($svg)) {
                continue;
            }

            $svg = trim($svg);
            if (!str_starts_with($svg, '<svg')) {
                continue;
            }

            $name = pathinfo($file, PATHINFO_FILENAME);
            $len = strlen($svg);
            $index[$name] = [$offset, $len];
            $dataChunks[] = $svg;
            $offset += $len;
            $compiled[] = $file;
        }

        if (empty($index)) {
            return [];
        }

        $datPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.dat';
        CompiledPaths::writeAtomic($datPath, implode('', $dataChunks));

        $idxPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.php';
        CompiledPaths::writeAtomic($idxPath, "<?php\nreturn " . var_export($index, true) . ";\n");

        if (function_exists('opcache_compile_file')) {
            @opcache_compile_file($idxPath);
        }

        return $compiled;
    }

    private function removeFiles(array $files): void
    {
        foreach ($files as $file) {
            @unlink($file);
        }
    }

    private function removeEmptyDirs(string $dir): void
    {
        $items = @scandir($dir);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path)) {
                $this->removeEmptyDirs($path);

                $remaining = @scandir($path);
                if ($remaining !== false && count($remaining) <= 2) {
                    @rmdir($path);
                }
            }
        }
    }
}
