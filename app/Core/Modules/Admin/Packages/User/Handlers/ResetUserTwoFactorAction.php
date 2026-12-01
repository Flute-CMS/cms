<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;

/**
 * Turns off the second factor of an account that lost it, from the player card; per-record authorization runs upstream.
 */
final class ResetUserTwoFactorAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        // The owner turns it off in the profile with a code; here it would skip that code.
        if (user()->getCurrentUser()?->id === $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.cant_self_reset_two_factor'), 'error');
        }

        if (!$user->hasTwoFactorEnabled()) {
            return ActionResult::make()->toast(__('auth.two_factor.disabled'), 'info');
        }

        app(AdminUsersService::class)->resetTwoFactor($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.two_factor_reset'), 'success')
            ->event('flute:surface.refresh')
            ->reload(PlayerCardPage::BODY)
            ->withDedicatedAudit();
    }
}
