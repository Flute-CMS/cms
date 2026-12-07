<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Closure;
use Flute\Core\Database\Entities\User;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Services\AuditLogService;
use FluteUpdateRunner;
use Throwable;

/**
 * The one audit row an engine update ends with. The runner's last steps run without the application,
 * so the first process that runs it afterwards writes the row and marks the journal.
 * The same moment tells the platform how the update went, so a release failing on some servers shows up there.
 */
final class UpdateOutcome
{
    private const REPORTED_PHASES = ['prepare', 'backup', 'switch', 'migrate', 'verify', 'finish'];

    /** @param (Closure(array<string, mixed>): void)|null $send */
    public function __construct(
        private readonly string $basePath,
        private readonly AuditLogService $audit,
        private readonly ?Closure $send = null,
    ) {
        require_once \dirname(__DIR__, 4) . '/bootstrap/update-runner.php';
    }

    public static function forApp(): self
    {
        return new self(\BASE_PATH, app(AuditLogService::class), static function (array $report): void {
            app(PlatformClient::class)->updateReport(
                app(PlatformInstallationStore::class)->installationToken(),
                $report,
            );
        });
    }

    /**
     * What the platform keeps about one finished update; null for a restore, which is not a release going out.
     *
     * @param array<string, mixed> $journal
     * @return array<string, mixed>|null
     */
    public static function report(array $journal): ?array
    {
        if (( $journal['mode'] ?? 'update' ) !== 'update') {
            return null;
        }

        $ok = ( $journal['phase'] ?? null ) === 'done';
        $error = is_array($journal['error'] ?? null) ? $journal['error'] : [];
        $log = is_array($journal['log'] ?? null) ? $journal['log'] : [];
        $last = is_array(end($log)) ? end($log) : [];
        // A rollback keeps where it broke in the error; a failed prepare or backup ends where it stood.
        $phase = $error['phase'] ?? $last['phase'] ?? null;
        $phase = in_array($phase, self::REPORTED_PHASES, true) ? $phase : 'prepare';
        $rolledBack = isset($error['phase']);
        $started = (int) ( $journal['started_at'] ?? 0 );
        $ended = (int) ( $last['at'] ?? time() );

        return [
            'slug' => 'flute-core',
            'from' => (string) ( $journal['from'] ?? '' ),
            'to' => (string) ( $journal['to'] ?? '' ),
            'outcome' => $ok ? 'success' : ( $rolledBack ? 'rolled_back' : 'aborted_prepare' ),
            'failed_phase' => $ok ? null : $phase,
            'failed_step' => $ok ? null : self::field($error['step'] ?? $last['step'] ?? null),
            'error_code' => $ok ? null : self::field($error['code'] ?? null),
            'php' => \PHP_VERSION,
            'server_api' => \PHP_SAPI,
            'db' => null,
            'duration_ms' => $started > 0 && $ended >= $started ? ( $ended - $started ) * 1000 : null,
        ];
    }

    private static function field(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, 200) : null;
    }

    public function record(): void
    {
        if (
            !self::isPending(FluteUpdateRunner::read($this->basePath)) || !FluteUpdateRunner::acquire($this->basePath)
        ) {
            return;
        }

        try {
            $journal = FluteUpdateRunner::read($this->basePath);
            if (!self::isPending($journal)) {
                return;
            }

            $ok = $journal['phase'] === 'done';
            $error = is_array($journal['error'] ?? null) ? $journal['error'] : [];
            $row = $this->audit->record(
                $ok ? 'admin.update.completed' : 'admin.update.failed',
                'update',
                'cms',
                [
                    'type' => 'cms',
                    'ok' => $ok,
                    'version' => (string) ( $journal['to'] ?? '' ),
                    'restore' => ( $journal['mode'] ?? 'update' ) === 'restore',
                    'code' => $ok ? null : (string) ( $error['code'] ?? '' ),
                    'message' => $ok ? null : (string) ( $error['message'] ?? '' ),
                ],
                $this->actor($journal),
            );
            if ($row !== null) {
                FluteUpdateRunner::write($this->basePath, ['audited' => true] + $journal);
                $this->sendReport($journal);
            }
        } finally {
            FluteUpdateRunner::release($this->basePath);
        }
    }

    /** @param array<string, mixed> $journal */
    private function sendReport(array $journal): void
    {
        $report = $this->send !== null ? self::report($journal) : null;
        if ($report === null) {
            return;
        }

        try {
            ( $this->send )($report);
        } catch (Throwable $e) {
            logs('platform')->info('The update report did not reach the platform: ' . $e->getMessage());
        }
    }

    /** @param array<string, mixed>|null $journal */
    private static function isPending(?array $journal): bool
    {
        return (
            $journal !== null
            && in_array($journal['phase'] ?? null, ['done', 'failed'], true)
            && empty($journal['audited'])
            && ( $journal['error']['code'] ?? null ) !== 'cancelled'
        );
    }

    /** @param array<string, mixed> $journal */
    private function actor(array $journal): ?User
    {
        $id = (int) ( $journal['actor_id'] ?? 0 );
        if ($id <= 0) {
            return null;
        }

        try {
            return User::findByPK($id);
        } catch (Throwable) {
            return null;
        }
    }
}
