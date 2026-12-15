<?php

declare(strict_types = 1);

use Flute\Core\Update\Package\OwnedPaths;
use Flute\Core\Update\Package\ReleaseManifest;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if ($argc < 5 || $argc > 6) {
    fwrite(
        STDERR,
        "usage: php scripts/release/build-manifest.php <tree> <version> <channel> <min_from> [tracked-list]\n",
    );
    exit(2);
}

[, $treeArg, $version, $channel, $minFrom] = $argv;
$trackedList = $argv[5] ?? null;

try {
    $tree = realpath($treeArg);
    if ($tree === false || !is_dir($tree)) {
        throw new RuntimeException("no such tree: {$treeArg}");
    }

    $tracked = null;
    if ($trackedList !== null) {
        $lines = file($trackedList, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException("cannot read {$trackedList}");
        }
        $tracked = array_flip($lines);
    }

    $composer = json_decode((string) file_get_contents($tree . '/composer.json'), true, 64, JSON_THROW_ON_ERROR);
    $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
    if (!is_string($require['php'] ?? null)) {
        throw new RuntimeException('composer.json has no require.php');
    }

    $extensions = [];
    foreach (array_keys($require) as $package) {
        if (str_starts_with((string) $package, 'ext-')) {
            $extensions[] = substr((string) $package, 4);
        }
    }
    sort($extensions, SORT_STRING);

    $files = [];
    $hashTree = static function (string $root, bool $onlyTracked) use ($tree, $tracked, &$files): void {
        if (!is_dir($tree . '/' . $root)) {
            throw new RuntimeException("the tree has no {$root}/");
        }

        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $tree . '/' . $root,
            FilesystemIterator::SKIP_DOTS,
        ));
        foreach ($entries as $entry) {
            if (!$entry->isFile()) {
                continue;
            }

            $path = substr($entry->getPathname(), strlen($tree) + 1);
            $skipped =
                $tracked !== null && !isset($tracked[$path])
                || str_starts_with($path, 'public/assets/icons/sprite-')
                || str_starts_with($path, 'public/assets/sprites/')
                || !OwnedPaths::isOwned($path);
            if ($onlyTracked && $skipped) {
                continue;
            }

            $files[$path] = (string) hash_file('sha256', $entry->getPathname());
        }
    };

    foreach ([...OwnedPaths::DIRS, ...OwnedPaths::DATA] as $dir) {
        $hashTree($dir, false);
    }

    foreach (OwnedPaths::TREES as $dir) {
        $hashTree($dir, true);
    }

    foreach (OwnedPaths::FILES as $file) {
        if (!is_file($tree . '/' . $file)) {
            throw new RuntimeException("the tree has no {$file}");
        }
        $files[$file] = (string) hash_file('sha256', $tree . '/' . $file);
    }

    $seeds = [];
    foreach (OwnedPaths::SEED_IF_ABSENT as $file) {
        if (is_file($tree . '/' . $file)) {
            $seeds[] = $file;
            $files[$file] = (string) hash_file('sha256', $tree . '/' . $file);
        }
    }

    ksort($files, SORT_STRING);

    $migrations = [];
    foreach (glob($tree . '/app/Core/Database/Migrations/*.php') ?: [] as $migration) {
        $migrations[] = substr($migration, strlen($tree) + 1);
    }
    sort($migrations, SORT_STRING);

    $manifest = ReleaseManifest::fromArray([
        'format' => 1,
        'version' => $version,
        'channel' => $channel,
        'min_from' => $minFrom,
        'php' => $require['php'],
        'extensions' => $extensions,
        'owned' => [
            'dirs' => OwnedPaths::DIRS,
            'trees' => OwnedPaths::TREES,
            'files' => OwnedPaths::FILES,
            'data' => OwnedPaths::DATA,
            'seed_if_absent' => $seeds,
        ],
        'files' => $files,
        'migrations' => $migrations,
    ]);

    if (file_put_contents($tree . '/' . ReleaseManifest::FILE, $manifest->canonicalJson()) === false) {
        throw new RuntimeException('cannot write the manifest');
    }

    echo ReleaseManifest::FILE, ': ', count($files), ' files, sha256 ', $manifest->sha256(), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'build-manifest: ' . $e->getMessage() . "\n");
    exit(1);
}
