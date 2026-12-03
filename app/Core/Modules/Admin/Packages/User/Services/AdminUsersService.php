<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\Support\AdminEntityRepository;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Services\TwoFactorService;

class AdminUsersService
{
    private ?AdminEntityRepository $entities = null;

    private ?UserAuditRecorder $userAudit = null;

    public function blockUser(User $user, array $data): void
    {
        $block = new UserBlock();
        $block->user = $user;
        $block->blockedBy = user()->getCurrentUser();
        $block->reason = $data['reason'];
        $block->blockedFrom = new DateTimeImmutable();
        $block->blockedUntil = $data['blockedUntil'] ? $this->parseDateTime($data['blockedUntil']) : null;
        $block->save();

        $this->userAudit()->blocked($user, $data);
        UserBlockChangedEvent::announce($user, true);
    }

    public function unblockUser(User $user): void
    {
        foreach ($user->blocksReceived as $block) {
            if (
                $block->isActive
                && ( $block->blockedUntil > new DateTimeImmutable() || $block->blockedUntil === null )
            ) {
                $block->isActive = false;
                $block->save();
            }
        }

        $this->userAudit()->unblocked($user);
        UserBlockChangedEvent::announce($user, false);
    }

    public function resetPassword(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->setPassword($password);
        $user->save();

        $this->clearUserSessions($user);

        $this->userAudit()->passwordReset($user);
    }

    /** For an account that lost its second factor: it signs in with the password alone and sets 2FA up again. */
    public function resetTwoFactor(User $user): void
    {
        app(TwoFactorService::class)->disableForUser($user, keepThisSession: false);
        $this->userAudit()->sessionsCleared($user);

        $this->userAudit()->twoFactorReset($user);
    }

    public function clearUserSessions(User $user): void
    {
        auth()->revokeSignIns($user);

        $this->userAudit()->sessionsCleared($user);
    }

    public function terminateSession(User $user, int $deviceId): void
    {
        if (!app(SessionDeviceService::class)->revoke($user, $deviceId)) {
            throw new DomainException(__('admin-users.messages.session_not_found'));
        }

        $this->userAudit()->sessionTerminated($user, $deviceId);
    }

    public function addSocialNetwork(User $user, array $data): void
    {
        $socialNetwork = $this->entities()->find(SocialNetwork::class, $data['socialNetwork']);
        if (!$socialNetwork) {
            throw new DomainException(__('admin-users.messages.social_not_found'));
        }

        $userSocialNetwork = new UserSocialNetwork();
        $userSocialNetwork->user = $user;
        $userSocialNetwork->socialNetwork = $socialNetwork;
        $userSocialNetwork->value = $data['value'];
        $userSocialNetwork->url = $data['url'];
        $userSocialNetwork->name = $data['name'];
        // The owner never proved this identity, so signing in with it never confirms them.
        $userSocialNetwork->setAdditional([UserSocialNetwork::LINKED_SIGNED_IN => true]);
        $userSocialNetwork->save();

        $this->userAudit()->socialNetworkAdded($user, (int) $userSocialNetwork->id);
    }

    public function toggleSocialNetworkVisibility(int $networkId): void
    {
        $network = UserSocialNetwork::findByPK($networkId);
        if (!$network) {
            throw new DomainException(__('admin-users.messages.social_not_found'));
        }

        $network->hidden = !$network->hidden;
        $network->save();

        $this->userAudit()->socialNetworkVisibilityToggled($networkId);
    }

    public function deleteSocialNetwork(int $networkId): void
    {
        $network = rep(UserSocialNetwork::class)->findByPK($networkId);
        if (!$network) {
            throw new DomainException(__('admin-users.messages.social_not_found'));
        }

        $this->userAudit()->socialNetworkDeleted($networkId);

        $network->delete();
    }

    private function parseDateTime(string $dateTimeString): DateTimeImmutable
    {
        $timezone = new DateTimeZone(config('app.timezone') ?: date_default_timezone_get());

        return new DateTimeImmutable($dateTimeString, $timezone);
    }

    private function entities(): AdminEntityRepository
    {
        return $this->entities ??= new AdminEntityRepository();
    }

    private function userAudit(): UserAuditRecorder
    {
        return $this->userAudit ??= new UserAuditRecorder();
    }
}
