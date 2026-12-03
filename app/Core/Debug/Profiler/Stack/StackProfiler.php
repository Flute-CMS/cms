<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Stack;

/**
 * Optional call-graph profiler on the PECL xhprof extension. Off unless the request opts in with
 * FLUTE_STACK_PROFILER=1 and the extension is loaded; the front controller starts it so the window
 * covers the whole request, and the stack collector drains it once the response is ready.
 * Builtins are not tracked (XHPROF_FLAGS_NO_BUILTINS): time spent inside a C function stays in the
 * self time of the PHP function that called it, so the profile never pretends to see inside C.
 */
final class StackProfiler
{
    private const ENV = 'FLUTE_STACK_PROFILER';
    private const DIR = 'logs/profiler/stack';
    private const LIMIT = 100;

    private static bool $started = false;

    private static mixed $marker = null;

    /** @var array<string,array<string,int>>|null */
    private static ?array $edges = null;

    public static function startIfRequested(): void
    {
        if (!function_exists('xhprof_enable') || getenv(self::ENV) !== '1') {
            return;
        }

        $marker = $_SERVER['FLUTE_REQUEST_START'] ?? null;
        if (self::$started && self::$marker === $marker) {
            return;
        }

        // A resident worker serves the next request in the same process: whatever a previous
        // request left collecting is dropped here, never merged into this one.
        @xhprof_disable();

        self::$started = true;
        self::$marker = $marker;
        self::$edges = null;

        xhprof_enable(defined('XHPROF_FLAGS_NO_BUILTINS') ? XHPROF_FLAGS_NO_BUILTINS : 0);
    }

    /**
     * Take the collected edges once per request; the stack collector is the only claimant.
     * The front controller enabled the extension raw (before the autoloader exists), so this
     * only re-checks the opt-in gates and takes whatever the request collected.
     *
     * @return array<string,array<string,int>>|null null when this request was not profiled
     */
    public static function drain(): ?array
    {
        if (self::$edges !== null || !function_exists('xhprof_disable') || getenv(self::ENV) !== '1') {
            return null;
        }

        $edges = xhprof_disable();

        // @phpstan-ignore function.alreadyNarrowedType (xhprof_disable returns false when nothing was enabled; the built-in signature says array)
        return is_array($edges) && $edges !== [] ? ( self::$edges = $edges ) : null;
    }

    /**
     * Persist the raw edges next to the request's Profile; null when the write failed.
     *
     * @param array<string,array<string,int>> $edges
     */
    public static function write(string $id, array $edges, string $url): ?string
    {
        try {
            $dir = self::dir();
            if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
                return null;
            }

            $payload = [
                'id' => $id,
                'url' => $url,
                'created' => time(),
                'sapi' => PHP_SAPI,
                'php' => PHP_VERSION,
                'flags' => 'no_builtins',
                'edges' => $edges,
            ];

            $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                // Frame names of eval'd code can carry non-UTF-8 bytes; substitute instead of failing.
                $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            }

            $file = $dir . '/' . $id . '.json';
            if (!is_string($json) || @file_put_contents($file, $json, LOCK_EX) === false) {
                return null;
            }

            self::prune();

            return $file;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Raw edges by the id stored in the Profile, or null when the file is gone.
     *
     * @return array<string,mixed>|null
     */
    public static function read(string $id): ?array
    {
        if (!preg_match('/^[a-zA-Z0-9]{4,40}$/', $id)) {
            return null;
        }

        $file = self::dir() . '/' . $id . '.json';
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? $data : null;
    }

    private static function prune(): void
    {
        $files = glob(self::dir() . '/*.json') ?: [];
        if (count($files) <= self::LIMIT) {
            return;
        }

        usort($files, static fn($a, $b) => @filemtime($a) <=> @filemtime($b));
        $excess = count($files) - self::LIMIT;
        for ($i = 0; $i < $excess; $i++) {
            @unlink($files[$i]);
        }
    }

    private static function dir(): string
    {
        return function_exists('storage_path') ? storage_path(self::DIR) : sys_get_temp_dir() . '/flute-' . self::DIR;
    }
}
