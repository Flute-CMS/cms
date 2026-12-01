<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Core\Modules\Profile\Requests\AddBalanceRequest;
use Flute\Core\Modules\Profile\Requests\BanUserRequest;
use Flute\Core\Modules\Profile\Requests\RemoveBalanceRequest;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

#[Route('api/profile/')]
#[Middleware(['auth', 'csrf'])]
class ProfileAdminActionsController extends BaseController
{
    #[Post('{id}/add-balance', middleware: ['can:admin.users', 'elevated'])]
    public function addBalance(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!$this->canChangeBalanceOf($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        $form = app(AddBalanceRequest::class)->validate();

        $amount = $form->float('amount');

        try {
            user()->adminChangeBalance(
                $amount,
                $targetUser,
                __('profile.admin_actions.balance_added_by', [
                    'admin' => user()->getCurrentUser()->name,
                ]),
                self::nonce($request),
            );

            $this->toast(__('profile.admin_actions.balance_added', ['amount' => $amount]), 'success');

            return $this->success(__('profile.admin_actions.balance_added', ['amount' => $amount]));
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    #[Post('{id}/remove-balance', middleware: ['can:admin.users', 'elevated'])]
    public function removeBalance(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!$this->canChangeBalanceOf($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        $form = app(RemoveBalanceRequest::class)->validate();

        $amount = $form->float('amount');

        // Clamp to the stored balance, not a possibly stale entity copy.
        $current = (float) db()->select('balance')->from('users')->where('id', $targetUser->id)->run()->fetchColumn();
        if ($current < $amount) {
            $amount = $current;
        }

        try {
            if ($amount > 0) {
                user()->adminChangeBalance(
                    -$amount,
                    $targetUser,
                    __('profile.admin_actions.balance_removed_by', [
                        'admin' => user()->getCurrentUser()->name,
                    ]),
                    self::nonce($request),
                );
            }

            $this->toast(__('profile.admin_actions.balance_removed', ['amount' => $amount]), 'success');

            return $this->success(__('profile.admin_actions.balance_removed', ['amount' => $amount]));
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    /** The modal's per-render nonce: a second post of the same form changes the balance once. */
    private static function nonce(FluteRequest $request): string
    {
        $nonce = $request->input('nonce');

        return is_string($nonce) && preg_match('/^[a-f0-9]{24}$/', $nonce) === 1 ? $nonce : bin2hex(random_bytes(12));
    }

    #[Post('{id}/ban', middleware: ['can:admin.users', 'elevated:moderation,id'])]
    public function banUser(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!user()->can($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        if (user()->getCurrentUser()?->id === $targetUser->id) {
            return $this->error(__('profile.admin_actions.cant_ban_self'), 403);
        }

        $form = app(BanUserRequest::class)->validate();

        $blockedUntil = $form->string('blocked_until');

        try {
            $block = new UserBlock();
            $block->user = $targetUser;
            $block->blockedBy = user()->getCurrentUser();
            $block->reason = $form->string('reason');
            $block->blockedFrom = new DateTimeImmutable();
            $block->blockedUntil = $blockedUntil !== '' ? $this->parseDateTime($blockedUntil) : null;
            $block->save();
            UserBlockChangedEvent::announce($targetUser, true);

            $this->toast(__('profile.admin_actions.user_banned'), 'success');

            return $this->success(__('profile.admin_actions.user_banned'));
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    #[Post('{id}/unban', middleware: ['can:admin.users', 'elevated:moderation,id'])]
    public function unbanUser(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::query()->where('id', $id)->load('blocksReceived')->fetchOne();

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!user()->can($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        try {
            foreach ($targetUser->blocksReceived as $block) {
                if ($block->isActive) {
                    $block->isActive = false;
                    $block->save();
                }
            }

            if ($targetUser instanceof User) {
                UserBlockChangedEvent::announce($targetUser, false);
            }

            $this->toast(__('profile.admin_actions.user_unbanned'), 'success');

            return $this->success(__('profile.admin_actions.user_unbanned'));
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    #[Get('{id}/modal/add-balance', middleware: 'can:admin.users')]
    public function getAddBalanceModal(FluteRequest $request, int $id): Response|View
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        return view('flute::components.profile-admin-actions.add-balance-modal', [
            'user' => $targetUser,
        ]);
    }

    #[Get('{id}/modal/remove-balance', middleware: 'can:admin.users')]
    public function getRemoveBalanceModal(FluteRequest $request, int $id): Response|View
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        return view('flute::components.profile-admin-actions.remove-balance-modal', [
            'user' => $targetUser,
        ]);
    }

    #[Get('{id}/modal/ban', middleware: 'can:admin.users')]
    public function getBanModal(FluteRequest $request, int $id): Response|View
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        return view('flute::components.profile-admin-actions.ban-modal', [
            'user' => $targetUser,
        ]);
    }

    #[Post('{id}/clear-sessions', middleware: ['can:admin.users', 'elevated:moderation,id'])]
    public function clearSessions(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!user()->can($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        if (user()->getCurrentUser()?->id === $targetUser->id) {
            return $this->error(__('profile.admin_actions.cant_clear_own_sessions'), 403);
        }

        try {
            auth()->revokeSignIns($targetUser);

            $this->toast(__('profile.admin_actions.sessions_cleared'), 'success');

            return $this->success(__('profile.admin_actions.sessions_cleared'));
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    #[Post('{id}/toggle-verified', middleware: ['can:admin.users', 'elevated:moderation,id'])]
    public function toggleVerified(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.users')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!user()->can($targetUser)) {
            return $this->error(__('def.no_permission'), 403);
        }

        try {
            $targetUser->verified = !$targetUser->verified;
            $targetUser->save();

            $message = $targetUser->verified
                ? __('profile.admin_actions.user_verified')
                : __('profile.admin_actions.user_unverified');

            $this->toast($message, 'success');

            return $this->success($message);
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    #[Post('{id}/toggle-approved', middleware: ['can:admin.boss', 'elevated:moderation,id'])]
    public function toggleApproved(FluteRequest $request, int $id): Response
    {
        if (!user()->can('admin.boss')) {
            return $this->error(__('def.no_permission'), 403);
        }

        $targetUser = User::findByPK($id);

        if (!$targetUser) {
            return $this->error(__('def.user_not_found'), 404);
        }

        try {
            $targetUser->approved = !$targetUser->approved;
            $targetUser->save();

            $message = $targetUser->approved
                ? __('profile.admin_actions.user_approved')
                : __('profile.admin_actions.user_unapproved');

            $this->toast($message, 'success');

            return $this->success($message);
        } catch (Throwable $e) {
            logs()->error($e);

            return $this->error(__('def.unknown_error'), 500);
        }
    }

    /**
     * Balance edits mint or burn money, so `admin.users` + canEditUser() (which
     * allows self and equal-priority peers) is not enough.
     */
    private function canChangeBalanceOf(User $targetUser): bool
    {
        $actor = user()->getCurrentUser();

        if ($actor === null || $actor->id === $targetUser->id) {
            return false;
        }

        if (!user()->can('admin.payments') || !user()->can($targetUser)) {
            return false;
        }

        return user()->can('admin.boss') || !$targetUser->hasPermission('admin.boss');
    }

    private function parseDateTime(string $dateTimeString): DateTimeImmutable
    {
        $timezone = new DateTimeZone(config('app.timezone') ?: date_default_timezone_get());

        return new DateTimeImmutable($dateTimeString, $timezone);
    }
}
