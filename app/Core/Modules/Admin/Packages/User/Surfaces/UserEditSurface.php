<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Surfaces;

use Flute\Admin\Packages\User\Handlers\AddUserSocialAction;
use Flute\Admin\Packages\User\Handlers\ResetUserPasswordAction;
use Flute\Admin\Packages\User\Handlers\UpdateUserAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\User;

/**
 * Action host for the account forms; the user comes from the trusted `id` param and is re-authorized on every mutation.
 */
final class UserEditSurface implements AdminSurface
{
    public const ID = 'users.edit';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.users');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $resolver = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? User::findByPK($id)
            : null;

        $registry->register(
            ActionDescriptor::make('update')
                ->requiresElevation()
                ->authorize('admin.users')
                ->authorizeRecord($resolver, 'users.edit', 'admin.users')
                ->handler(UpdateUserAction::class),
        );

        $registry->register(
            ActionDescriptor::make('resetPassword')
                ->requiresElevation()
                ->authorize('admin.users')
                ->authorizeRecord($resolver, 'users.edit', 'admin.users')
                ->handler(ResetUserPasswordAction::class),
        );

        $registry->register(
            ActionDescriptor::make('addSocial')
                ->requiresElevation()
                ->authorize('admin.users')
                ->authorizeRecord($resolver, 'users.edit', 'admin.users')
                ->handler(AddUserSocialAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? User::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return 'users.edit';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.users';
    }

    /**
     * No body: the account is edited on the player page; this surface only hosts its actions.
     */
    public function render(PageContext $context): ?string
    {
        return null;
    }
}
