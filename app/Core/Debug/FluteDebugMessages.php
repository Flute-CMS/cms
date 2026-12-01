<?php

declare(strict_types = 1);

namespace Flute\Core\Debug;

/**
 * Request-scoped collector of dumps, log messages and timers for the Flute debug bar.
 * Observes only: nothing changes program behaviour; in production every entry point is a cheap no-op.
 */
final class FluteDebugMessages
{
    private const MAX = 200;
    private const MAX_TIMERS = 100;

    /** @var array<int,array{label:string,value:string,level:string,caller:string,ts:float}> */
    private static array $entries = [];

    /** @var array<string,float> label => milliseconds */
    private static array $timers = [];

    /** @var array<string,float> label => start microtime(true), while running */
    private static array $running = [];

    /**
     * Formats the value immediately so later mutations do not change what the bar shows. Returns the value for inlining.
     */
    public static function dump(mixed $value, ?string $label = null, string $level = 'dump'): mixed
    {
        if (!self::active() || count(self::$entries) >= self::MAX) {
            return $value;
        }

        self::$entries[] = [
            'label' => (string) ( $label ?? '' ),
            'value' => self::format($value),
            'level' => self::normLevel($level),
            'caller' => self::caller(),
            'ts' => microtime(true),
        ];

        return $value;
    }

    /** Record a plain text log line at the given level (info/warning/error). */
    public static function message(string $text, string $level = 'info'): void
    {
        if (!self::active() || count(self::$entries) >= self::MAX) {
            return;
        }

        self::$entries[] = [
            'label' => '',
            'value' => $text,
            'level' => self::normLevel($level),
            'caller' => self::caller(),
            'ts' => microtime(true),
        ];
    }

    /** Add a finished timer measured elsewhere (milliseconds). */
    public static function measure(string $label, float $ms): void
    {
        if (!self::active() || count(self::$timers) >= self::MAX_TIMERS) {
            return;
        }

        self::$timers[$label] = ( self::$timers[$label] ?? 0 ) + max(0, $ms);
    }

    /** Begin a named timer. */
    public static function start(string $label): void
    {
        if (self::active()) {
            self::$running[$label] = microtime(true);
        }
    }

    /** End a named timer started with {@see start()}. */
    public static function stop(string $label): void
    {
        if (!self::active() || !isset(self::$running[$label])) {
            return;
        }

        self::measure($label, ( microtime(true) - self::$running[$label] ) * 1000);
        unset(self::$running[$label]);
    }

    /** @return array<int,array{label:string,value:string,level:string,caller:string,ts:float}> */
    public static function all(): array
    {
        return self::$entries;
    }

    /** @return array<string,float> */
    public static function timers(): array
    {
        return self::$timers;
    }

    public static function count(): int
    {
        return count(self::$entries);
    }

    private static function active(): bool
    {
        return function_exists('is_debug') && is_debug();
    }

    private static function normLevel(string $level): string
    {
        $l = strtolower($level);

        return in_array($l, ['dump', 'info', 'warning', 'error', 'success'], true) ? $l : 'info';
    }

    /** First application frame above the bdump()/dbg() helper as "file.php:42". */
    private static function caller(): string
    {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);

        foreach ($frames as $f) {
            $file = (string) ( $f['file'] ?? '' );
            if ($file === '' || str_contains($file, 'Debug' . DIRECTORY_SEPARATOR . 'FluteDebugMessages')) {
                continue;
            }
            // Skip the thin bdump()/dbg() wrapper defined in app/Helpers.
            if (str_contains(str_replace('\\', '/', $file), '/app/Helpers/')) {
                continue;
            }

            $norm = str_replace('\\', '/', $file);
            $pos = strpos($norm, '/app/');
            $rel = $pos !== false ? substr($norm, $pos + 1) : basename($norm);

            return $rel . ':' . (int) ( $f['line'] ?? 0 );
        }

        return '';
    }

    /**
     * Depth- and size-limited rendering of any value, run once at dump time, with recursion guards.
     */
    public static function format(mixed $value, int $maxDepth = 4): string
    {
        return self::export($value, 0, $maxDepth, []);
    }

    /** @param array<int,int> $seen object ids already visited (recursion guard) */
    private static function export(mixed $v, int $depth, int $maxDepth, array $seen): string
    {
        if ($v === null) {
            return 'null';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        if (is_string($v)) {
            $s = mb_strlen($v) > 400 ? mb_substr($v, 0, 400) . '…' : $v;

            return "'" . $s . "'" . ( mb_strlen($v) > 40 ? ' (' . mb_strlen($v) . ')' : '' );
        }
        if (is_resource($v)) {
            return 'resource(' . get_resource_type($v) . ')';
        }

        if (is_array($v)) {
            if ($depth >= $maxDepth) {
                return 'array(' . count($v) . ') […]';
            }

            return self::exportPairs('array(' . count($v) . ')', $v, $depth, $maxDepth, $seen);
        }

        if (is_object($v)) {
            $id = spl_object_id($v);
            if (in_array($id, $seen, true)) {
                return $v::class . ' {*recursion*}';
            }
            if ($depth >= $maxDepth) {
                return $v::class . ' {…}';
            }
            $seen[] = $id;
            $props = get_object_vars($v);

            return self::exportPairs($v::class, $props, $depth, $maxDepth, $seen);
        }

        return '(unknown)';
    }

    /**
     * @param array<int|string,mixed> $items
     * @param array<int,int> $seen
     */
    private static function exportPairs(string $head, array $items, int $depth, int $maxDepth, array $seen): string
    {
        if ($items === []) {
            return $head . ' []';
        }

        $pad = str_repeat('  ', $depth + 1);
        $parts = [];
        $i = 0;

        foreach ($items as $k => $vv) {
            if ($i++ >= 50) {
                $parts[] = $pad . '… ' . ( count($items) - 50 ) . ' more';
                break;
            }
            $key = is_int($k) ? (string) $k : "'" . $k . "'";
            $parts[] = $pad . $key . ' => ' . self::export($vv, $depth + 1, $maxDepth, $seen);
        }

        return $head . " [\n" . implode(",\n", $parts) . "\n" . str_repeat('  ', $depth) . ']';
    }
}
