<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DomainException;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Throwable;

final class ResetUserPasswordAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $password = (string) $ctx->input('password');
        $confirmation = (string) $ctx->input('password_confirmation');

        $errors = [];
        if (mb_strlen($password) < 8) {
            $errors['password'] = __('admin-users.edit.password_min');
        } elseif ($password !== $confirmation) {
            $errors['password_confirmation'] = __('admin-users.edit.password_mismatch');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            app(AdminUsersService::class)->resetPassword($user, $password);
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(
                $e instanceof DomainException ? $e->getMessage() : __('def.unknown_error'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-users.messages.password_reset_success'), 'success')
            ->event('flute:surface.refresh')
            ->withDedicatedAudit();
    }
}
