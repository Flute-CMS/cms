<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy;

use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\JobDispatcherInterface;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Services\AuditLogService;

/**
 * GDPR entry point: every method only enqueues a background job, so the request returns at once.
 * requestErase() fails closed: it never enqueues an erasure for an admin.boss account.
 */
final class PrivacyService
{
    public const SELF_EXPORT_WINDOW = 86_400;

    public function __construct(
        private readonly JobDispatcherInterface $queue,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Enqueue a personal-data export for the given user.
     *
     * Returns the token that names the export file; re-requesting with it overwrites that file.
     */
    public function requestExport(User $user, #[\SensitiveParameter] ?string $token = null): string
    {
        $token = $this->normalizeToken($token);

        $this->audit->record('privacy.export_requested', 'user', $user->id, ['token' => $token]);

        $this->queue->push(ExportUserDataJob::class, [
            'user_id' => $user->id,
            'token' => $token,
        ]);

        return $token;
    }

    /**
     * "Download my data" from the account settings: at most one request per
     * {@see self::SELF_EXPORT_WINDOW}, and the job notifies the user with a
     * download link when the archive is ready.
     *
     * @return string|null the export token, or null when rate-limited
     */
    public function requestSelfExport(User $user, ?int $now = null): ?string
    {
        $now ??= time();
        $stamp = GdprPaths::requestStamp($user->id);

        if (is_file($stamp) && (int) filemtime($stamp) > ( $now - self::SELF_EXPORT_WINDOW )) {
            return null;
        }

        GdprPaths::ensureExportDir();
        touch($stamp, $now);

        $token = $this->normalizeToken(null);

        $this->audit->record('privacy.export_requested', 'user', $user->id, ['token' => $token, 'self' => true]);

        $this->queue->push(ExportUserDataJob::class, [
            'user_id' => $user->id,
            'token' => $token,
            'notify' => true,
        ]);

        return $token;
    }

    /**
     * Enqueues an erasure of the user's personal data; refused for admin.boss accounts.
     * The job re-checks this at run time, so a stale job never erases a since-promoted admin.
     *
     * @return bool true when an erasure was enqueued, false when refused.
     */
    public function requestErase(User $user): bool
    {
        if ($this->isProtected($user)) {
            $this->audit->record('privacy.erase_refused', 'user', $user->id, ['reason' => 'protected_account']);

            return false;
        }

        $token = $this->normalizeToken(null);

        $this->audit->record('privacy.erase_requested', 'user', $user->id, ['token' => $token]);

        $this->queue->push(EraseUserDataJob::class, [
            'user_id' => $user->id,
            'token' => $token,
            // Without the flag the job is a no-op, so a bare pushed job cannot erase anyone.
            'confirmed' => true,
        ]);

        return true;
    }

    private function isProtected(User $user): bool
    {
        return $user->hasPermission('admin.boss');
    }

    private function normalizeToken(#[\SensitiveParameter] ?string $token): string
    {
        $token = $token === null ? '' : preg_replace('/[^a-zA-Z0-9]/', '', $token);

        if (!is_string($token) || $token === '') {
            return bin2hex(random_bytes(16));
        }

        return substr($token, 0, 64);
    }
}
