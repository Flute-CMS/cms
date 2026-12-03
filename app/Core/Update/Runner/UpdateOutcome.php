<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Flute\Core\Database\Entities\User;
use Flute\Core\Services\AuditLogService;
use FluteUpdateRunner;
use Throwable;

/**
 * The one audit row an engine update ends with. The runner's last steps run without the application,
 * so the first process that runs it afterwards writes the row and marks the journal.
 */
final class UpdateOutcome
{
    public function __construct(
        private readonly string $basePath,
        private readonly AuditLogService $audit,
    ) {
        require_once \dirname(__DIR__, 4) . '/bootstrap/update-runner.php';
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
            }
        } finally {
            FluteUpdateRunner::release($this->basePath);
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
