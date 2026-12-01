<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Support;

use Flute\Admin\Packages\User\Handlers\ApplyPendingEmailAction;
use Flute\Admin\Packages\User\Handlers\CancelPendingEmailAction;
use Flute\Admin\Packages\User\Handlers\ClearUserSessionsAction;
use Flute\Admin\Packages\User\Handlers\DeleteUserAction;
use Flute\Admin\Packages\User\Handlers\DeleteUserSocialAction;
use Flute\Admin\Packages\User\Handlers\EraseUserDataAction;
use Flute\Admin\Packages\User\Handlers\ExportUserDataAction;
use Flute\Admin\Packages\User\Handlers\ExtendUserRoleAction;
use Flute\Admin\Packages\User\Handlers\ResetUserTwoFactorAction;
use Flute\Admin\Packages\User\Handlers\RevokeUserRoleAction;
use Flute\Admin\Packages\User\Handlers\SendVerificationEmailAction;
use Flute\Admin\Packages\User\Handlers\TerminateUserSessionAction;
use Flute\Admin\Packages\User\Handlers\ToggleUserSocialAction;
use Flute\Admin\Packages\User\Handlers\UnblockUserAction;
use Flute\Admin\Packages\User\Handlers\VerifyUserEmailAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Database\Entities\User;

/**
 * Account mutations from the account partials; every host shares this registry so the record gate cannot drift.
 */
final class UserPageActions
{
    /** @var array<string, array{class-string, string}> */
    private const RECORD_ACTIONS = [
        'unblockUser' => [UnblockUserAction::class, 'users.edit'],
        'clearUserSessions' => [ClearUserSessionsAction::class, 'users.edit'],
        'resetUserTwoFactor' => [ResetUserTwoFactorAction::class, 'users.edit'],
        'verifyUserEmail' => [VerifyUserEmailAction::class, 'users.edit'],
        'sendVerificationEmail' => [SendVerificationEmailAction::class, 'users.edit'],
        'terminateSession' => [TerminateUserSessionAction::class, 'users.edit'],
        'applyPendingEmail' => [ApplyPendingEmailAction::class, 'users.edit'],
        'cancelPendingEmail' => [CancelPendingEmailAction::class, 'users.edit'],
        'toggleUserSocial' => [ToggleUserSocialAction::class, 'users.edit'],
        'deleteUserSocial' => [DeleteUserSocialAction::class, 'users.edit'],
        'extendUserRole' => [ExtendUserRoleAction::class, 'users.edit'],
        'revokeUserRole' => [RevokeUserRoleAction::class, 'users.edit'],
        'exportUserData' => [ExportUserDataAction::class, 'users.edit'],
        'eraseUserData' => [EraseUserDataAction::class, 'users.delete'],
        'deleteUser' => [DeleteUserAction::class, 'users.delete'],
    ];

    private const ELEVATED = [
        'unblockUser',
        'clearUserSessions',
        'terminateSession',
        'verifyUserEmail',
        'applyPendingEmail',
        'resetUserTwoFactor',
        'extendUserRole',
        'revokeUserRole',
        'eraseUserData',
        'deleteUser',
    ];

    /** Reversible moderation of an account. */
    private const MODERATION = ['unblockUser', 'clearUserSessions', 'terminateSession', 'verifyUserEmail'];

    public static function register(ActionRegistry $registry): ActionRegistry
    {
        $resolver = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? User::findByPK($id)
            : null;

        foreach (self::RECORD_ACTIONS as $name => [$handler, $ability]) {
            $registry->register(
                ActionDescriptor::make($name)
                    ->authorize('admin.users')
                    ->authorizeRecord($resolver, $ability, 'admin.users')
                    ->requiresElevation(
                        in_array($name, self::ELEVATED, true),
                        in_array($name, self::MODERATION, true) ? ElevationClass::Moderation : ElevationClass::Strict,
                        static fn(PageContext $c): int => (int) $c->input('id'),
                    )
                    ->handler($handler),
            );
        }

        return $registry;
    }
}
