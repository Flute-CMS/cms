<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\Packages\AvatarFrames\Surfaces\CosmeticGrantSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Services\CosmeticShopService;

/** Grant the item to one user, or take it back (which unequips a priced item). */
final class GrantCosmeticAction
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $item = $this->kind->find((int) $ctx->input('id'));
        $user = User::findByPK((int) $ctx->input('user_id'));

        if ($item === null) {
            return ActionResult::make()->toast(__('admin-avatar-frames.messages.not_found'), 'error');
        }

        if (!$user instanceof User) {
            return ActionResult::make()->validationErrors(['user_id' => __('admin-avatar-frames.grant.no_user')]);
        }

        if ($ctx->input('op') === 'revoke') {
            $changed = CosmeticShopService::revoke($user, $this->kind, $item->id);
            events()->dispatch(new UserChangedEvent($user), UserChangedEvent::NAME);

            return ActionResult::make()
                ->toast(
                    __($changed ? 'admin-avatar-frames.grant.revoked' : 'admin-avatar-frames.grant.not_owned'),
                    $changed ? 'success' : 'info',
                )
                ->closeSurface(CosmeticGrantSurface::idFor($this->kind))
                ->reload('avatar-frames-table');
        }

        CosmeticShopService::grant($user, $this->kind, $item->id);

        return ActionResult::make()
            ->toast(__('admin-avatar-frames.grant.granted', ['name' => $user->name]), 'success')
            ->closeSurface(CosmeticGrantSurface::idFor($this->kind))
            ->reload('avatar-frames-table');
    }
}
