<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * PSR logger decorator that accumulates Cycle DBAL SQL time per request.
 * Timing is always tracked; the file log is written only when database.debug is enabled.
 */
class DatabaseTimingLogger implements LoggerInterface
{
    use LoggerTrait;

    private const MAX_QUERIES_PER_REQUEST = 100;

    private LoggerInterface $inner;

    private bool $logToFile;

    private static float $totalTime = 0.0;

    private static int $totalCount = 0;

    /**
     * @var array<int, array{query: string, time: float, caller: ?string}>
     */
    private static array $queries = [];

    public function __construct(LoggerInterface $inner, bool $logToFile = true)
    {
        $this->inner = $inner;
        $this->logToFile = $logToFile;
    }

    public static function getTotalTime(): float
    {
        return self::$totalTime;
    }

    public static function getTotalCount(): int
    {
        return self::$totalCount;
    }

    /**
     * @return array<int, array{query: string, time: float}>
     */
    public static function getQueries(): array
    {
        return self::$queries;
    }

    /**
     * @return array<int, array{query: string, time: float}>
     */
    public static function getSlowestQueries(int $limit = 10): array
    {
        $queries = self::$queries;
        usort($queries, static fn($a, $b) => $b['time'] <=> $a['time']);

        return array_slice($queries, 0, $limit);
    }

    public static function reset(): void
    {
        self::$totalTime = 0.0;
        self::$totalCount = 0;
        self::$queries = [];
    }

    /**
     * Adds the elapsed time from a Cycle DBAL log message (like '... {elapsed: 2.34ms}' or '... 2.34 ms') to the totals.
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        self::$totalCount++;
        $elapsed = 0.0;

        if (isset($context['elapsed'])) {
            $elapsed = (float) $context['elapsed'];
            if ($elapsed > 1) {
                $elapsed /= 1000;
            }
            self::$totalTime += $elapsed;
        } else {
            if (preg_match('/([0-9.]+)\s*ms/iu', (string) $message, $m)) {
                $elapsed = (float) $m[1] / 1000;
                self::$totalTime += $elapsed;
            } elseif (preg_match('/([0-9.]+)\s*s/iu', (string) $message, $m)) {
                $elapsed = (float) $m[1];
                self::$totalTime += $elapsed;
            }
        }

        if ($elapsed > 0 && count(self::$queries) < self::MAX_QUERIES_PER_REQUEST) {
            $query = self::normalizeQuery((string) $message);
            self::$queries[] = [
                'query' => $query,
                'time' => $elapsed,
                'caller' => self::captureCaller(),
            ];
        }

        if ($this->logToFile) {
            $this->inner->log($level, $message, $context);
        }
    }

    /**
     * First application frame that issued the query. Dev-only: the backtrace is skipped outside debug.
     */
    private static function captureCaller(): ?string
    {
        if (!function_exists('is_debug') || !is_debug()) {
            return null;
        }

        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40);

        foreach ($frames as $i => $frame) {
            $file = $frame['file'] ?? '';
            if ($file === '') {
                continue;
            }

            $norm = str_replace('\\', '/', $file);
            if (str_contains($norm, '/vendor/') || str_contains($norm, '/app/Core/Database/')) {
                continue;
            }

            $pos = strpos($norm, '/app/');
            if ($pos === false) {
                continue;
            }

            $rel = substr($norm, $pos + 1) . ':' . ( $frame['line'] ?? 0 );
            // The next frame up names the method that issued the call.
            $next = $frames[$i + 1] ?? null;
            if ($next !== null) {
                $fn =
                    ( isset($next['class']) ? self::shortClass((string) $next['class']) . '::' : '' )
                    . $next['function'];

                return $rel . '|' . $fn;
            }

            return $rel;
        }

        return null;
    }

    private static function shortClass(string $class): string
    {
        $parts = explode('\\', $class);

        return end($parts);
    }

    private static function normalizeQuery(string $query): string
    {
        $query = preg_replace('/\s+/', ' ', trim($query));

        $query = preg_replace('/\d+(\.\d+)?\s*(ms|s)$/i', '', $query);
        // String literals carry password hashes and tokens into the profiles kept on disk.
        $query = trim((string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "'?'", (string) $query));

        // Long enough for a real SELECT column list: the dev indicator and profiler show it whole.
        if (strlen($query) > 1000) {
            $query = substr($query, 0, 997) . '...';
        }

        return $query;
    }
}
