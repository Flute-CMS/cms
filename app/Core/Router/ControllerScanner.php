<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;

/**
 * Filesystem discovery for attribute-routed controllers: directory scans,
 * PSR-4 class-name derivation and change fingerprints. Holds only
 * per-request memoization; persistent caching stays in AttributeRouteLoader.
 */
class ControllerScanner
{
    /** @var array<string,mixed> memoized scans and file→class results */
    private array $memo = [];

    /**
     * @param array<int|string,string> $directories
     * @return list<string>
     */
    public function existingDirectories(array $directories): array
    {
        $out = [];
        foreach ($directories as $dir) {
            if (!is_string($dir) || $dir === '') {
                continue;
            }

            if (is_dir($dir)) {
                $out[] = $dir;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $directories
     * @return list<string>
     */
    public function scan(array $directories, string $namespace): array
    {
        $directories = $this->existingDirectories($directories);
        if ($directories === []) {
            return [];
        }

        $memoKey = 'dirs_' . md5(implode('|', $directories) . '_' . $namespace);

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        $classNames = [];
        $finder = new Finder();
        $finder->files()->name('*.php')->in($directories);

        try {
            foreach ($finder as $file) {
                $className = $this->classNameFromFile($file, $directories, $namespace);
                if ($className && class_exists($className)) {
                    $classNames[] = $className;
                }
            }
        } catch (DirectoryNotFoundException $e) {
            if (function_exists('logs')) {
                logs('router')->warning('Controller directory scan skipped: ' . $e->getMessage());
            }

            return $this->memo[$memoKey] = [];
        }

        return $this->memo[$memoKey] = $classNames;
    }

    /**
     * Recursive stat fingerprint (path, mtime, size) of every PHP file under the directories.
     * Not memoized: it must observe edits made during the same process.
     *
     * @param ?int $newest set to the latest mtime seen
     */
    public function directoriesFingerprint(array $directories, ?int &$newest = null): string
    {
        $parts = [];
        $newest = 0;

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS,
            ));

            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $parts[] = $file->getPathname() . ':' . $file->getMTime() . ':' . $file->getSize();
                $newest = max($newest, (int) $file->getMTime());
            }
        }

        sort($parts);

        return md5(implode('|', $parts));
    }

    /**
     * Content fingerprint (stat + sha1) of a class file and its parent chain.
     * Not memoized: it must observe edits made during the same process.
     */
    public function classFingerprint(string $className): string
    {
        if (!class_exists($className)) {
            return 'missing';
        }

        $class = new ReflectionClass($className);

        $parts = [];
        do {
            $file = $class->getFileName();
            if (is_string($file) && is_file($file)) {
                $parts[] = $file . ':' . filemtime($file) . ':' . filesize($file) . ':' . sha1_file($file);
            }

            $class = $class->getParentClass();
        } while ($class !== false);

        return md5(implode('|', $parts));
    }

    /**
     * The class file and its parents' files with their stat, for a check that needs neither reflection nor content.
     *
     * @return array<string,string> file => "mtime:size"
     */
    public function classFiles(string $className): array
    {
        if (!class_exists($className)) {
            return [];
        }

        $class = new ReflectionClass($className);

        $files = [];
        do {
            $file = $class->getFileName();
            if (is_string($file) && is_file($file)) {
                $files[] = $file;
            }

            $class = $class->getParentClass();
        } while ($class !== false);

        return $this->statOf($files);
    }

    /**
     * @param list<string> $files
     * @return array<string,string> file => "mtime:size"; a missing file reads as "0:0"
     */
    public function statOf(array $files): array
    {
        $stat = [];

        foreach ($files as $file) {
            $stat[$file] = (int) @filemtime($file) . ':' . (int) @filesize($file);
        }

        return $stat;
    }

    private function classNameFromFile(SplFileInfo $file, array $directories, string $namespace): ?string
    {
        $path = $file->getRealPath();
        $memoKey = 'file_' . md5($path . '|' . $namespace);

        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey];
        }

        $basePath = null;
        foreach ($directories as $directory) {
            $realDirectory = realpath($directory);
            if ($realDirectory && str_starts_with($path, $realDirectory)) {
                $basePath = $realDirectory;

                break;
            }
        }

        if ($basePath === null) {
            return $this->memo[$memoKey] = null;
        }

        $relativePath = substr($path, strlen($basePath) + 1);
        $relativePathWithoutExtension = substr($relativePath, 0, -4);
        $namespaceSegments = str_replace(DIRECTORY_SEPARATOR, '\\', $relativePathWithoutExtension);

        return $this->memo[$memoKey] = $namespace . '\\' . $namespaceSegments;
    }
}
