<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Exception\StatementException;
use Flute\Core\Database\Support\Deadlocks;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DeadlocksTest extends TestCase
{
    public function test_a_transaction_turned_away_twice_is_done_on_the_third_run(): void
    {
        $runs = 0;
        $result = Deadlocks::retried(static function () use (&$runs): string {
            $runs++;
            if ($runs < 3) {
                throw self::refused($runs === 1 ? 1213 : 1020);
            }

            return 'written';
        }, db: $this->database());

        self::assertSame('written', $result);
        self::assertSame(3, $runs);
    }

    public function test_it_gives_up_after_the_attempts_and_never_repeats_another_failure(): void
    {
        $runs = 0;
        try {
            Deadlocks::retried(
                static function () use (&$runs): never {
                    $runs++;

                    throw self::refused(1205);
                },
                2,
                $this->database(),
            );
            self::fail('the lock wait was swallowed');
        } catch (StatementException) {
            self::assertSame(2, $runs);
        }

        $runs = 0;
        try {
            Deadlocks::retried(static function () use (&$runs): never {
                $runs++;

                throw self::refused(1062);
            }, db: $this->database());
            self::fail('a duplicate key was swallowed');
        } catch (StatementException) {
            self::assertSame(1, $runs, 'a duplicate key is not a meeting of two writers');
        }

        self::assertFalse(Deadlocks::met(new RuntimeException('Deadlock 1213 in words only')));
    }

    public function test_inside_an_outer_transaction_the_work_runs_once(): void
    {
        $runs = 0;
        try {
            Deadlocks::retried(static function () use (&$runs): never {
                $runs++;

                throw self::refused(1213);
            }, db: $this->database(level: 1));
            self::fail('the deadlock was swallowed');
        } catch (StatementException) {
            self::assertSame(1, $runs, 'only the outermost transaction can start over');
        }
    }

    public function test_a_statement_on_its_own_runs_again_without_a_transaction_around_it(): void
    {
        $runs = 0;
        $db = $this->createMock(DatabaseInterface::class);
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('getTransactionLevel')->willReturn(0);
        $db->method('getDriver')->willReturn($driver);
        $db->expects(self::never())->method('transaction');

        $result = Deadlocks::again(static function () use (&$runs): int {
            if (++$runs === 1) {
                throw self::refused(1213);
            }

            return 7;
        }, db: $db);

        self::assertSame(7, $result);
        self::assertSame(2, $runs);

        $runs = 0;
        try {
            Deadlocks::again(static function () use (&$runs): never {
                $runs++;

                throw self::refused(1213);
            }, db: $this->database(level: 1));
            self::fail('the deadlock was swallowed');
        } catch (StatementException) {
            self::assertSame(1, $runs, 'a deadlock inside a transaction rolled all of it back');
        }
    }

    public function test_a_statement_turned_away_every_time_is_tried_four_times_by_default(): void
    {
        $runs = 0;
        try {
            Deadlocks::again(static function () use (&$runs): never {
                $runs++;

                throw self::refused(1213);
            }, db: $this->database());
            self::fail('the deadlock was swallowed');
        } catch (StatementException) {
            self::assertSame(4, $runs);
        }
    }

    private static function refused(int $code): StatementException
    {
        $cause = new PDOException('refused');
        $cause->errorInfo = ['40001', $code, 'refused'];

        return new StatementException($cause, 'UPDATE x');
    }

    private function database(int $level = 0): DatabaseInterface
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('getTransactionLevel')->willReturn($level);

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('getDriver')->willReturn($driver);
        $db->method('transaction')->willReturnCallback(static fn(callable $work): mixed => $work($db));

        return $db;
    }
}
