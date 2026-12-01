<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\MySQL\MySQLDriver;
use Cycle\Database\StatementInterface;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * reserve() uses FOR UPDATE SKIP LOCKED only on engines that support it, plain FOR UPDATE otherwise.
 */
final class DatabaseQueueReserveSqlTest extends FluteTestCase
{
    /**
     * @return array<string, array{0:string, 1:bool}>
     */
    public static function engineProvider(): array
    {
        return [
            'mariadb 11.8.8 supports' => ['11.8.8-MariaDB', true],
            'mariadb 10.6 supports' => ['10.6.0-MariaDB', true],
            'mariadb 10.5 falls back' => ['10.5.20-MariaDB', false],
            'mysql 8.0 supports' => ['8.0.36', true],
            'mysql 5.7 falls back' => ['5.7.44', false],
            'sqlite-ish falls back' => ['3.45.0', false],
            'garbage falls back' => ['unknown', false],
            'empty falls back' => ['', false],
        ];
    }

    #[DataProvider('engineProvider')]
    public function test_engine_support_detection(string $version, bool $expected): void
    {
        self::assertSame($expected, DatabaseQueue::engineSupportsSkipLocked($version));
    }

    public function test_reserve_uses_skip_locked_on_supporting_engine(): void
    {
        $sql = $this->captureReserveSql('11.8.8-MariaDB');

        self::assertStringContainsString('FOR UPDATE SKIP LOCKED', $sql);
    }

    public function test_reserve_falls_back_to_plain_for_update(): void
    {
        $sql = $this->captureReserveSql('5.7.44');

        self::assertStringContainsString('FOR UPDATE', $sql);
        self::assertStringNotContainsString('SKIP LOCKED', $sql);
    }

    public function test_reserve_reclaims_stale_reservations(): void
    {
        $sql = $this->captureReserveSql('8.0.36');

        // Visibility timeout: rows of a crashed worker (stale reserved_at) are selectable again.
        self::assertStringContainsString('`reserved_at` IS NULL OR `reserved_at` <', $sql);
    }

    public function test_lease_is_retry_after_unless_the_job_declares_a_longer_timeout(): void
    {
        self::assertSame(90, DatabaseQueue::leaseSeconds(\Flute\Core\Queue\Jobs\SendEmailJob::class, 90));
        self::assertSame(3600, DatabaseQueue::leaseSeconds(
            \Flute\Tests\Unit\Core\Queue\Fixtures\LongLeaseJobFixture::class,
            90,
        ));
        self::assertSame(7200, DatabaseQueue::leaseSeconds(
            \Flute\Tests\Unit\Core\Queue\Fixtures\LongLeaseJobFixture::class,
            7200,
        ));
        self::assertSame(90, DatabaseQueue::leaseSeconds('No\\Such\\Job', 90));
    }

    private function captureReserveSql(string $version): string
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database
            ->method('getDriver')
            ->willReturn(MySQLDriver::create(new MySQLDriverConfig(new TcpConnectionConfig('x'))));

        $versionStmt = $this->createMock(StatementInterface::class);
        $versionStmt->method('fetch')->willReturn(['v' => $version]);

        $emptyStmt = $this->createMock(StatementInterface::class);
        $emptyStmt->method('fetch')->willReturn(false);

        $capturedSql = '';

        $database
            ->method('query')
            ->willReturnCallback(static function (string $sql) use ($versionStmt, $emptyStmt, &$capturedSql) {
                if (stripos($sql, 'VERSION()') !== false) {
                    return $versionStmt;
                }

                if (stripos($sql, 'FROM') !== false && stripos($sql, 'reserved_at') !== false) {
                    $capturedSql = $sql;
                }

                return $emptyStmt;
            });

        ( new DatabaseQueue($database) )->reserve();

        return $capturedSql;
    }
}
