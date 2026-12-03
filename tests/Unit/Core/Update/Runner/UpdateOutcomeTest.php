<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use ArrayObject;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Update\Runner\UpdateOutcome;
use Flute\Tests\Support\FluteTestCase;
use FluteUpdateRunner;
use ReflectionClass;

final class UpdateOutcomeTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-outcome-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app/update', 0o775, true);
        require_once \dirname(__DIR__, 5) . '/bootstrap/update-runner.php';
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_a_finished_update_leaves_one_row(): void
    {
        $rows = new ArrayObject();
        $audit = $this->audit($rows);
        $this->journal(['phase' => 'done', 'to' => '2.1.0']);

        ( new UpdateOutcome($this->base, $audit) )->record();
        ( new UpdateOutcome($this->base, $audit) )->record();

        self::assertCount(1, $rows);
        self::assertSame('admin.update.completed', $rows[0]['action']);
        self::assertSame('2.1.0', $rows[0]['payload']['version']);
        self::assertTrue(FluteUpdateRunner::read($this->base)['audited']);
    }

    public function test_a_failed_update_records_its_reason(): void
    {
        $rows = new ArrayObject();
        $audit = $this->audit($rows);
        $this->journal([
            'phase' => 'failed',
            'to' => '2.1.0',
            'error' => ['code' => 'opcache_stale', 'message' => 'x'],
        ]);

        ( new UpdateOutcome($this->base, $audit) )->record();

        self::assertSame('admin.update.failed', $rows[0]['action']);
        self::assertSame('opcache_stale', $rows[0]['payload']['code']);
    }

    public function test_a_cancelled_or_running_update_records_nothing(): void
    {
        $rows = new ArrayObject();
        $audit = $this->audit($rows);
        foreach ([['phase' => 'failed', 'error' => ['code' => 'cancelled']], ['phase' => 'migrate']] as $journal) {
            $this->journal($journal + ['to' => '2.1.0']);
            ( new UpdateOutcome($this->base, $audit) )->record();
        }

        self::assertCount(0, $rows);
    }

    public function test_a_row_the_audit_refused_is_tried_again(): void
    {
        $audit = $this->audit(new ArrayObject(), refuse: true);
        $this->journal(['phase' => 'done', 'to' => '2.1.0']);

        ( new UpdateOutcome($this->base, $audit) )->record();

        self::assertArrayNotHasKey('audited', FluteUpdateRunner::read($this->base));
    }

    public function test_the_platform_hears_once_how_the_update_went(): void
    {
        $sent = new ArrayObject();
        $send = static function (array $report) use ($sent): void {
            $sent[] = $report;
        };
        $this->journal([
            'phase' => 'done',
            'from' => '2.0.0',
            'to' => '2.1.0',
            'started_at' => 100,
            'log' => [
                ['at' => 130, 'phase' => 'finish', 'step' => 'close', 'code' => 'ok', 'message' => ''],
            ],
        ]);

        ( new UpdateOutcome($this->base, $this->audit(new ArrayObject()), $send) )->record();
        ( new UpdateOutcome($this->base, $this->audit(new ArrayObject()), $send) )->record();

        self::assertCount(1, $sent);
        self::assertSame('success', $sent[0]['outcome']);
        self::assertSame('2.0.0', $sent[0]['from']);
        self::assertNull($sent[0]['failed_phase']);
        self::assertSame(30_000, $sent[0]['duration_ms']);
    }

    public function test_the_report_names_where_the_update_broke(): void
    {
        $rolledBack = UpdateOutcome::report([
            'phase' => 'failed',
            'from' => '2.0.0',
            'to' => '2.1.0',
            'error' => ['code' => 'migration_failed', 'phase' => 'migrate', 'step' => 'migrations'],
        ]);
        self::assertSame(['rolled_back', 'migrate', 'migrations', 'migration_failed'], [
            $rolledBack['outcome'] ?? null,
            $rolledBack['failed_phase'] ?? null,
            $rolledBack['failed_step'] ?? null,
            $rolledBack['error_code'] ?? null,
        ]);

        $prepare = UpdateOutcome::report([
            'phase' => 'failed',
            'from' => '2.0.0',
            'to' => '2.1.0',
            'error' => ['code' => 'disk_full'],
            'log' => [['at' => 1, 'phase' => 'backup', 'step' => 'dump', 'code' => 'disk_full', 'message' => '']],
        ]);
        self::assertSame(['aborted_prepare', 'backup', 'dump'], [
            $prepare['outcome'] ?? null,
            $prepare['failed_phase'] ?? null,
            $prepare['failed_step'] ?? null,
        ]);

        self::assertNull(UpdateOutcome::report(['phase' => 'done', 'mode' => 'restore', 'to' => '2.0.0']));
    }

    /** @param array<string, mixed> $journal */
    private function journal(array $journal): void
    {
        FluteUpdateRunner::write(
            $this->base,
            $journal + ['id' => 'a1b2c3d4-0000-4000-8000-000000000000', 'mode' => 'update'],
        );
    }

    /** @param ArrayObject<int, array{action: string, payload: array<string, mixed>|null}> $rows */
    private function audit(ArrayObject $rows, bool $refuse = false): AuditLogService
    {
        return new class($rows, $refuse) extends AuditLogService {
            /** @param ArrayObject<int, array{action: string, payload: array<string, mixed>|null}> $rows */
            public function __construct(
                private readonly ArrayObject $rows,
                private readonly bool $refuse,
            ) {
            }

            public function record(
                string $action,
                string $entity,
                string|int|null $entityId = null,
                ?array $payload = null,
                ?User $actor = null,
                ?string $ip = null,
            ): ?AuditLog {
                if ($this->refuse) {
                    return null;
                }
                $this->rows[] = ['action' => $action, 'payload' => $payload];

                return ( new ReflectionClass(AuditLog::class) )->newInstanceWithoutConstructor();
            }
        };
    }
}
