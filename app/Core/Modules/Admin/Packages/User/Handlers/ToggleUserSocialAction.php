<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DomainException;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Throwable;

final class ToggleUserSocialAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $networkId = (int) $ctx->input('networkId');
        $network = $networkId > 0 ? UserSocialNetwork::findByPK($networkId) : null;

        if ($network === null || $network->user->id !== $user->id) {
            return ActionResult::make()->toast(__('admin-users.messages.social_not_found'), 'error');
        }

        try {
            app(AdminUsersService::class)->toggleSocialNetworkVisibility($networkId);
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(
                $e instanceof DomainException ? $e->getMessage() : __('def.unknown_error'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-users.messages.social_visibility_changed'), 'success')
            ->event('flute:surface.refresh')
            ->reload('user-socials-card')
            ->withDedicatedAudit();
    }
}
