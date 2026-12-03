<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

/**
 * Ban a site account. Per-record authorization runs upstream (descriptor guard).
 */
final class BlockUserAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (user()->getCurrentUser()?->id === $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.cant_self_block'), 'error');
        }

        $reason = trim((string) $ctx->input('reason', ''));
        if ($reason === '') {
            return ActionResult::make()->validationErrors(['reason' => __('admin-users.edit.reason_required')]);
        }

        // Preset term in days, `custom` = the picked date, anything else = forever.
        $duration = (string) $ctx->input('duration', 'custom');
        $until = match (true) {
            in_array($duration, ['1', '7', '30'], true) => ( new DateTimeImmutable(
                '+' . $duration . ' days',
                self::tz(),
            ) )->format('Y-m-d H:i'),
            $duration === 'custom' => trim((string) $ctx->input('blockedUntil', '')),
            default => '',
        };

        if ($duration === 'custom' && ( $until === '' || strtotime($until) === false || strtotime($until) <= time() )) {
            return ActionResult::make()->validationErrors(['blockedUntil' => __('admin-users.roles.until_invalid')]);
        }

        app(AdminUsersService::class)->blockUser($user, ['reason' => $reason, 'blockedUntil' => $until]);

        return ActionResult::make()->toast(__('admin-users.messages.block_success'), 'success')->withDedicatedAudit();
    }

    /** The zone {@see AdminUsersService::blockUser()} parses the date in. */
    private static function tz(): DateTimeZone
    {
        return new DateTimeZone((string) ( config('app.timezone') ?: date_default_timezone_get() ));
    }
}
