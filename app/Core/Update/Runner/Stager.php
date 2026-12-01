<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Package\OwnedPaths;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Updaters\CmsPackageRecord;
use RuntimeException;
use ZipArchive;

/**
 * The prepare steps that bring a signed release into `storage/app/update/stage/<id>/`. Each takes the journal and
 * returns it; a step cut by its deadline sets `next = more` and goes on from its cursor in the next call. Errors are
 * RuntimeExceptions whose message starts with a code (`verify_sha256: …`), as the runner reports them.
 */
final class Stager
{
    public const ROOT = 'storage/app/update/';

    private const CHUNK = 1 << 20;

    private const RUNNER_FILES = ['update-runner.php', 'update-switch.php'];

    public function __construct(
        private readonly string $basePath,
        private readonly SignedRelease $verifier,
    ) {
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function fetch(array $j, float $deadline): array
    {
        $id = (string) $j['id'];
        $j['paths']['archive'] ??= self::ROOT . $id . '/package.zip';
        $j['paths']['stage'] ??= self::ROOT . 'stage/' . $id;

        $source = (string) ( $j['source']['archive'] ?? '' );
        $size = @filesize($source);
        $in = $size === false ? false : @fopen($source, 'rb');
        if ($in === false) {
            throw new RuntimeException('fetch_failed: the release archive cannot be read');
        }

        $target = $this->path($j['paths']['archive']);
        $this->directory(dirname($target));
        $offset = (int) ( $j['fetch_offset'] ?? 0 );
        $out = @fopen($target, 'c+b');

        try {
            if ($out === false || !ftruncate($out, max(0, $offset)) || fseek($out, $offset) !== 0) {
                throw new RuntimeException('fetch_failed: cannot write ' . $j['paths']['archive']);
            }
            fseek($in, $offset);
            do {
                $chunk = (string) fread($in, self::CHUNK);
                if ($chunk === '') {
                    break;
                }
                if (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('fetch_failed: the disk may be full');
                }
                $offset += strlen($chunk);
            } while ($offset < $size && microtime(true) < $deadline);
            fflush($out);
        } finally {
            fclose($in);
            if ($out !== false) {
                fclose($out);
            }
        }

        $j['fetch_offset'] = $offset;
        if ($offset < $size) {
            $j['next'] = 'more';
        }

        return $j;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function verify(array $j): array
    {
        try {
            $manifest = $this->verifier->verify(
                $this->path($j['paths']['archive']),
                (array) ( $j['source']['sidecar'] ?? [] ),
            );
        } catch (ReleaseVerificationException $e) {
            throw new RuntimeException('verify_' . $e->reason . ': ' . $e->getMessage(), 0, $e);
        }

        if ($manifest->version !== (string) ( $j['to'] ?? '' )) {
            throw new RuntimeException('verify_version: the archive holds ' . $manifest->version);
        }

        $j['manifest_sha256'] = $manifest->sha256();

        return $j;
    }

    /**
     * Copies entry by entry instead of ZipArchive::extractTo(), which keeps the archive's mtimes: opcache with
     * validate_timestamps would take a file with an unchanged mtime for the cached old one.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function extract(array $j, float $deadline): array
    {
        $zip = new ZipArchive();
        if ($zip->open($this->path($j['paths']['archive']), ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('extract_failed: the archive is not a zip file');
        }

        $stage = $this->path($j['paths']['stage']);
        $index = (int) ( $j['extract_index'] ?? 0 );
        $count = $zip->numFiles;

        try {
            while ($index < $count) {
                $this->extractEntry($zip, $index, $stage);
                $index++;
                if (microtime(true) >= $deadline) {
                    break;
                }
            }
        } finally {
            $zip->close();
        }

        $j['extract_index'] = $index;
        if ($index < $count) {
            $j['next'] = 'more';
        }

        return $j;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function hashes(array $j, float $deadline): array
    {
        $stage = $this->path($j['paths']['stage']);
        $manifest = $this->stagedManifest($stage);
        if (!hash_equals((string) ( $j['manifest_sha256'] ?? '' ), $manifest->sha256())) {
            throw new RuntimeException('hash_manifest: the staged manifest is not the verified one');
        }

        $paths = array_keys($manifest->files);
        $cursor = (int) ( $j['hash_cursor'] ?? 0 );
        while (isset($paths[$cursor])) {
            $path = (string) $paths[$cursor];
            if (!hash_equals($manifest->files[$path], (string) @hash_file('sha256', $stage . '/' . $path))) {
                throw new RuntimeException('hash_mismatch: ' . $path);
            }
            $cursor++;
            if (microtime(true) >= $deadline) {
                break;
            }
        }

        $j['hash_cursor'] = $cursor;
        if (isset($paths[$cursor])) {
            $j['next'] = 'more';
        }

        return $j;
    }

    /**
     * Owned files the site changed since the installed release: a warning, the switch keeps them in the backup.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function modified(array $j, float $deadline): array
    {
        $installed = json_decode((string) @file_get_contents($this->path(CmsPackageRecord::INSTALLED)), true);
        $files = is_array($installed['files'] ?? null) ? $installed['files'] : [];
        $paths = array_keys($files);
        $cursor = (int) ( $j['modified_cursor'] ?? 0 );
        $changes = (array) ( $j['local_changes'] ?? [] );

        while (isset($paths[$cursor])) {
            $path = (string) $paths[$cursor];
            $live = $this->path($path);
            if (
                OwnedPaths::isSafe($path)
                && is_file($live)
                && !hash_equals((string) $files[$path], (string) hash_file('sha256', $live))
            ) {
                $changes[] = $path;
            }
            $cursor++;
            if (microtime(true) >= $deadline) {
                break;
            }
        }

        $j['modified_cursor'] = $cursor;
        $j['local_changes'] = array_values(array_unique($changes));
        if (isset($paths[$cursor])) {
            $j['next'] = 'more';
        }

        return $j;
    }

    /**
     * The runner of the new release drives this update: it comes from the stage, never from the live bootstrap/.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function runner(array $j): array
    {
        $stage = $this->path($j['paths']['stage']) . '/bootstrap/';
        $runner = self::ROOT . 'runner-' . $j['id'];
        $this->directory($this->path($runner));

        foreach (self::RUNNER_FILES as $file) {
            if (!is_file($stage . $file) || !@copy($stage . $file, $this->path($runner) . '/' . $file)) {
                throw new RuntimeException('runner_missing: bootstrap/' . $file . ' is not in the release');
            }
        }

        $j['paths']['runner'] = $runner;

        return $j;
    }

    private function extractEntry(ZipArchive $zip, int $index, string $stage): void
    {
        $name = (string) $zip->getNameIndex($index);
        $path = rtrim($name, '/');
        if (!OwnedPaths::isSafe($path)) {
            throw new RuntimeException('unsafe_entry: ' . $name);
        }

        $target = $stage . '/' . $path;
        if (str_ends_with($name, '/')) {
            $this->directory($target);

            return;
        }

        $this->directory(dirname($target));
        $in = $zip->getStreamIndex($index);
        $out = @fopen($target, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('extract_failed: ' . $path);
        }

        try {
            if (stream_copy_to_stream($in, $out) === false) {
                throw new RuntimeException('extract_failed: ' . $path);
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    private function stagedManifest(string $stage): ReleaseManifest
    {
        try {
            return ReleaseManifest::fromJson((string) @file_get_contents($stage . '/' . ReleaseManifest::FILE));
        } catch (InvalidReleaseManifestException $e) {
            throw new RuntimeException('hash_manifest: ' . $e->getMessage(), 0, $e);
        }
    }

    private function directory(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('stage_not_writable: ' . $dir);
        }
    }

    private function path(mixed $relative): string
    {
        return rtrim($this->basePath, '/') . '/' . (string) $relative;
    }
}
