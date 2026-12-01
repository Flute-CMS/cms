<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs panel: records of the default logs() channel, buffered in memory.
 *
 * Must be attached early in the request (boot()): collectors are built after the response, so earlier records are lost.
 *
 *
 * ponytail: buffers only the default "flute" channel (what logs() returns and
 * where nearly all app logging goes). Per-channel capture would need a
 * LoggerService hook — add that only if other channels prove worth surfacing.
 */
final class LogsCollector extends AbstractDataCollector
{
    /** Cap kept records so a chatty request can't bloat the stored profile. */
    public const MAX_RECORDS = 1000;

    private const SENSITIVE = '/pass|secret|token|key|auth|csrf|cookie|sess|hash|salt|otp|pin/i';

    /** Shared in-memory buffer, attached once per process by {@see boot()}. */
    private static ?TestHandler $handler = null;

    /**
     * Attach the in-memory log buffer to the logs() logger. Idempotent,
     * dev-gated, fail-safe. Must run EARLY (before request logging) — the
     * Integration phase calls it from DebugServiceProvider.
     */
    public static function boot(): void
    {
        if (self::$handler !== null) {
            return;
        }

        if (!function_exists('is_debug') || !is_debug()) {
            return;
        }

        try {
            // A resident worker keeps this handler for every request, debug or not: the buffer must stay bounded.
            $handler = new class(Level::Debug) extends TestHandler {
                protected function write(LogRecord $record): void
                {
                    if (count($this->records) < LogsCollector::MAX_RECORDS) {
                        parent::write($record);
                    }
                }
            };
            $handler->setBubble(true); // never swallow — records still reach the file logger

            if (function_exists('logs')) {
                logs()->pushHandler($handler);
                self::$handler = $handler;
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
        }
    }

    /** The handler stays attached for the worker's life; what it buffered belongs to the request that wrote it. */
    public static function forgetRecords(): void
    {
        self::$handler?->reset();
    }

    public function collect(Request $request, Response $response): void
    {
        if (self::$handler === null) {
            $this->setData([
                'available' => false,
                'total' => 0,
                'counts' => ['error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0],
                'records' => [],
            ]);

            return;
        }

        $counts = ['error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0];
        $records = [];

        foreach (self::$handler->getRecords() as $rec) {
            [$level, $levelName, $channel, $message, $context, $time] = $this->readRecord($rec);
            if ($level === null) {
                continue;
            }

            $bucket = $this->bucket($level);
            $counts[$bucket]++;

            if (count($records) < self::MAX_RECORDS) {
                $records[] = [
                    'bucket' => $bucket,
                    'level' => $levelName,
                    'channel' => $channel,
                    'message' => mb_strlen($message) > 2000 ? mb_substr($message, 0, 2000) . '…' : $message,
                    'context' => $this->stringifyContext($context),
                    'time' => $time,
                ];
            }
        }

        self::$handler->reset();

        $this->setData([
            'available' => true,
            'total' => array_sum($counts),
            'counts' => $counts,
            'records' => $records,
        ]);
    }

    public function getName(): string
    {
        return 'logs';
    }

    public function getToolbarSegment(): ?string
    {
        // Hidden in the toolbar when there is nothing to show.
        $total = $this->getInt('total');

        return $total > 0 ? (string) $total : null;
    }

    public function getStatus(): string
    {
        $counts = $this->getArray('counts');
        if ((int) ( $counts['error'] ?? 0 ) > 0) {
            return 'error';
        }
        if ((int) ( $counts['warning'] ?? 0 ) > 0) {
            return 'warning';
        }

        return 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M4 6h.01"></path><path d="M4 12h.01"></path><path d="M4 18h.01"></path>'
            . '<path d="M8 6h2"></path><path d="M8 12h2"></path><path d="M8 18h2"></path>'
            . '<path d="M14 6h6"></path><path d="M14 12h6"></path><path d="M14 18h6"></path></svg>'
        );
    }

    /**
     * Normalises one buffered record; level is null for an unrecognised record so the caller can skip it.
     *
     * @return array{0:?int,1:string,2:string,3:string,4:array<string,mixed>,5:string}
     */
    private function readRecord(mixed $rec): array
    {
        if ($rec instanceof LogRecord) {
            return [
                $rec->level->value,
                $rec->level->getName(),
                $rec->channel,
                $rec->message,
                $rec->context,
                $rec->datetime->format('H:i:s.v'),
            ];
        }

        if (is_array($rec)) {
            $dt = $rec['datetime'] ?? null;

            return [
                isset($rec['level']) ? (int) $rec['level'] : null,
                (string) ( $rec['level_name'] ?? '' ),
                (string) ( $rec['channel'] ?? '' ),
                (string) ( $rec['message'] ?? '' ),
                is_array($rec['context'] ?? null) ? $rec['context'] : [],
                $dt instanceof \DateTimeInterface ? $dt->format('H:i:s.v') : (string) ( $dt ?? '' ),
            ];
        }

        return [null, '', '', '', [], ''];
    }

    /** Maps a log level into one of the four panel buckets. */
    private function bucket(int $level): string
    {
        return match (true) {
            $level >= Level::Error->value => 'error',
            $level >= Level::Warning->value => 'warning',
            $level >= Level::Info->value => 'info',
            default => 'debug',
        };
    }

    /**
     * Flattens a log context to a short, length-capped string; sensitive keys are masked.
     *
     * @param array<string,mixed> $context
     */
    private function stringifyContext(array $context): string
    {
        if ($context === []) {
            return '';
        }

        $flat = [];
        foreach ($context as $k => $v) {
            $key = (string) $k;
            if (preg_match(self::SENSITIVE, $key)) {
                $flat[$key] = '••••••';

                continue;
            }
            $flat[$key] = $this->scalarise($v);
        }

        $json = json_encode($flat, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $json = $json === false ? '' : $json;

        return mb_strlen($json) > 800 ? mb_substr($json, 0, 800) . '…' : $json;
    }

    private function scalarise(mixed $v): mixed
    {
        if (is_scalar($v) || $v === null) {
            return $v;
        }
        if ($v instanceof \Throwable) {
            return $v::class . ': ' . $v->getMessage();
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format(\DateTimeInterface::ATOM);
        }
        if (is_object($v)) {
            return $v instanceof \Stringable ? (string) $v : $v::class;
        }
        if (is_array($v)) {
            return array_map(fn($item) => $this->scalarise($item), $v);
        }

        return '(' . gettype($v) . ')';
    }
}
