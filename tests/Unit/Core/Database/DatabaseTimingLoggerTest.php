<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\AbstractLogger;

final class DatabaseTimingLoggerTest extends FluteTestCase
{
    protected function setUp(): void
    {
        DatabaseTimingLogger::reset();
    }

    protected function tearDown(): void
    {
        DatabaseTimingLogger::reset();
    }

    public function test_logger_accumulates_elapsed_context_and_can_suppress_inner_logging(): void
    {
        $inner = new ArrayLogger();
        $logger = new DatabaseTimingLogger($inner, logToFile: false);

        $logger->info('SELECT * FROM users', ['elapsed' => 25.0]);

        self::assertSame(1, DatabaseTimingLogger::getTotalCount());
        self::assertSame(0.025, DatabaseTimingLogger::getTotalTime());
        self::assertSame(
            [['query' => 'SELECT * FROM users', 'time' => 0.025, 'caller' => null]],
            DatabaseTimingLogger::getQueries(),
        );
        self::assertSame([], $inner->records);
    }

    public function test_logger_parses_ms_and_seconds_from_message_and_sorts_slowest_queries(): void
    {
        $logger = new DatabaseTimingLogger(new ArrayLogger());

        $logger->debug('SELECT fast FROM table 2.5 ms');
        $logger->debug('SELECT slow FROM table 0.2 s');

        self::assertSame(2, DatabaseTimingLogger::getTotalCount());
        self::assertEqualsWithDelta(0.2025, DatabaseTimingLogger::getTotalTime(), 0.00001);
        self::assertSame(
            [
                ['query' => 'SELECT slow FROM table', 'time' => 0.2, 'caller' => null],
                ['query' => 'SELECT fast FROM table', 'time' => 0.0025, 'caller' => null],
            ],
            DatabaseTimingLogger::getSlowestQueries(2),
        );
    }

    public function test_logger_caps_tracked_query_samples_but_keeps_total_count(): void
    {
        $logger = new DatabaseTimingLogger(new ArrayLogger(), logToFile: false);

        for ($i = 0; $i < 105; $i++) {
            $logger->debug('SELECT ' . $i . ' 1 ms');
        }

        self::assertSame(105, DatabaseTimingLogger::getTotalCount());
        self::assertCount(100, DatabaseTimingLogger::getQueries());
    }

    public function test_recorded_queries_hide_string_literals(): void
    {
        $logger = new DatabaseTimingLogger(new ArrayLogger(), logToFile: false);
        $logger->debug("UPDATE users SET password = '$2y\$10\$se\\'cret', note = 'it''s' WHERE id = 7 2 ms");

        self::assertSame(
            "UPDATE users SET password = '?', note = '?' WHERE id = 7",
            DatabaseTimingLogger::getQueries()[0]['query'] ?? null,
        );
    }
}

final class ArrayLogger extends AbstractLogger
{
    /**
     * @var array<int, array{level: mixed, message: string|\Stringable, context: array<string, mixed>}>
     */
    public array $records = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
    }
}
