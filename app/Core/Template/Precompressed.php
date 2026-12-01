<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

/**
 * Writes a brotli copy (`<file>.br`) beside a built asset once, so the server sends it as is instead of compressing per request.
 * Needs the brotli extension or binary; without either nothing is written and gzip stays on the fly.
 */
final class Precompressed
{
    // Compression still occupies the HTTP worker after the response.
    private const QUALITY = 5;

    private static ?string $binary = null;

    /** @var array<string, true>|null files waiting for their copy; null while copies are written at once */
    private static ?array $pending = null;

    private static bool $flushesAtExit = false;

    public static function write(string $path, string $content): void
    {
        if (strlen($content) < 1024 || !preg_match('/\.(css|js|svg)$/', $path)) {
            return;
        }

        if (self::$pending !== null) {
            // A file rewritten in place keeps its old copy beside it, and the server would send that one until the flush.
            @unlink($path . '.br');
            self::$pending[$path] = true;

            return;
        }

        self::store($path, self::compress($content));
    }

    public static function defer(): void
    {
        self::$pending ??= [];

        // A request that dies before its flush still leaves the copies: nothing else would write them until the next build.
        if (!self::$flushesAtExit) {
            self::$flushesAtExit = true;
            register_shutdown_function(self::flush(...));
        }
    }

    public static function flush(): void
    {
        $paths = array_keys(self::$pending ?? []);
        self::$pending = null;

        foreach ($paths as $path) {
            // Runs after the answer is sent: a copy that cannot be made (a full disk) is skipped, never a crash page.
            try {
                $before = self::stamp($path);
                $content = @file_get_contents($path);
                if (!is_string($content)) {
                    continue;
                }

                $compressed = self::compress($content);

                // Rebuilt meanwhile: that build writes its own copy, and this one no longer matches the file.
                if (self::stamp($path) === $before) {
                    self::store($path, $compressed);
                }
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause The page itself is already served; logging could fail the same way.
            }
        }
    }

    /** @return array{int|false, int|false} */
    private static function stamp(string $path): array
    {
        clearstatcache(true, $path);

        return [@filemtime($path), @filesize($path)];
    }

    private static function compress(string $content): ?string
    {
        $compressed = function_exists('brotli_compress')
            ? brotli_compress($content, self::QUALITY, BROTLI_TEXT)
            : self::viaBinary($content);

        return is_string($compressed) && $compressed !== '' ? $compressed : null;
    }

    private static function store(string $path, ?string $compressed): void
    {
        $copy = $path . '.br';
        // Renamed in: the server sends the copy as is, a half-written one included.
        $tmp = $copy . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if ($compressed === null || @file_put_contents($tmp, $compressed) === false || !@rename($tmp, $copy)) {
            @unlink($tmp);
            @unlink($copy);
        }
    }

    private static function viaBinary(string $content): ?string
    {
        self::$binary ??= self::findBinary();
        if (self::$binary === '' || !function_exists('proc_open')) {
            return null;
        }

        // Input from a file and stderr discarded: with pipes both ways the two processes can wait on each other.
        $input = @tempnam(sys_get_temp_dir(), 'flute-br');
        if ($input === false || @file_put_contents($input, $content) === false) {
            return null;
        }

        try {
            $process = @proc_open(
                [self::$binary, '-c', '-q', (string) self::QUALITY],
                [
                    ['file', $input, 'r'],
                    ['pipe', 'w'],
                    ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'w'],
                ],
                $pipes,
            );
            if (!is_resource($process)) {
                return null;
            }

            $out = stream_get_contents($pipes[1]);
            fclose($pipes[1]);

            return proc_close($process) === 0 && is_string($out) ? $out : null;
        } finally {
            @unlink($input);
        }
    }

    private static function findBinary(): string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '' && @is_executable($dir . '/brotli')) {
                return $dir . '/brotli';
            }
        }

        return '';
    }
}
