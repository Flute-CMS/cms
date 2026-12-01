<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Support;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Database\Entities\User;

/**
 * Audit collaborator for admin user mutations; fail-soft, never alters the committed mutation.
 */
final class UserAuditRecorder
{
    public function __construct(
        private readonly AdminAuditRecorder $audit = new AdminAuditRecorder(),
    ) {
    }

    /**
     * Accepts any user-shaped object; id is read defensively so an uninitialized typed property never fails the audit write.
     *
     * @param array<string,mixed> $payload
     */
    public function record(string $action, object|int|null $user, array $payload = []): void
    {
        $entityId = is_object($user) ? $user->id ?? null : $user;

        if (!is_int($entityId) && $user !== null) {
            // Fail-soft by design, but a lost attribution on a security event must stay visible in logs (CWE-778).
            logs()->warning("audit: {$action} recorded without entity id (unresolvable user attribution)");
        }

        $this->audit->record($action, 'user', is_int($entityId) ? $entityId : null, $payload);
    }

    public function deleted(User $user): void
    {
        $this->record('admin.user_deleted', $user, [
            'email' => $user->email,
            'name' => $user->name,
        ]);
    }

    public function updated(User $user): void
    {
        $this->record('admin.user_updated', $user, [
            'email' => $user->email,
            'name' => $user->name,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function blocked(User $user, array $data): void
    {
        $this->record('admin.user_blocked', $user, [
            'reason' => $data['reason'] ?? null,
            'blocked_until' => $data['blockedUntil'] ?? null,
        ]);
    }

    public function unblocked(User $user): void
    {
        $this->record('admin.user_unblocked', $user);
    }

    public function passwordReset(User $user): void
    {
        $this->record('admin.user_password_reset', $user);
    }

    public function twoFactorReset(User $user): void
    {
        $this->record('admin.user_two_factor_reset', $user);
    }

    public function sessionsCleared(User $user): void
    {
        $this->record('admin.user_sessions_cleared', $user);
    }

    public function sessionTerminated(User $user, int $deviceId): void
    {
        $this->record('admin.user_session_terminated', $user, ['device_id' => $deviceId]);
    }

    public function socialNetworkAdded(User $user, int $networkId): void
    {
        $this->record('admin.user_social_added', $user, ['network_id' => $networkId]);
    }

    public function socialNetworkVisibilityToggled(int $networkId): void
    {
        $this->record('admin.user_social_visibility_toggled', null, ['network_id' => $networkId]);
    }

    public function socialNetworkDeleted(int $networkId): void
    {
        $this->record('admin.user_social_deleted', null, ['network_id' => $networkId]);
    }

    public function twoFactorEnabled(object $user): void
    {
        $this->record('auth.2fa_enabled', $user);
    }

    public function twoFactorDisabled(object $user): void
    {
        $this->record('auth.2fa_disabled', $user);
    }

    public function twoFactorRecoveryRegenerated(object $user): void
    {
        $this->record('auth.2fa_recovery_regenerated', $user);
    }

    public function profileUpdated(object $user): void
    {
        $this->record('auth.profile_updated', $user);
    }

    public function accountUpdated(object $user, bool $emailChanged = false): void
    {
        $this->record('auth.account_updated', $user, ['email_changed' => $emailChanged]);
    }

    public function passwordChanged(object $user): void
    {
        $this->record('auth.password_changed', $user);
    }

    public function privacyUpdated(object $user): void
    {
        $this->record('auth.privacy_updated', $user, ['hidden' => $user->hidden ?? null]);
    }

    public function socialVisibilityToggled(object $user, string $socialKey): void
    {
        $this->record('auth.social_visibility_toggled', $user, ['social_key' => $socialKey]);
    }

    public function socialRemoved(object $user, string $socialKey): void
    {
        $this->record('auth.social_removed', $user, ['social_key' => $socialKey]);
    }

    public function selfDeleted(object $user): void
    {
        $this->record('auth.account_deleted', $user, [
            'email' => $user->email ?? null,
            'login' => $user->login ?? null,
        ]);
    }

    public function notificationChannelsUpdated(object $user): void
    {
        $this->record('auth.notification_channels_updated', $user);
    }

    public function notificationTemplatesUpdated(object $user): void
    {
        $this->record('auth.notification_templates_updated', $user);
    }
}
