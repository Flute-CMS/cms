<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Core\Services\EmailService;
use Throwable;

/**
 * Issues a fresh verification token and emails the confirmation link; per-record authorization runs upstream.
 */
final class SendVerificationEmailAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (!$user->email) {
            return ActionResult::make()->toast(__('admin-users.messages.no_email'), 'error');
        }

        // Its token would be accepted by /confirm-email and apply the unconfirmed new address.
        if (!empty($user->pendingEmail)) {
            return ActionResult::make()->toast(__('admin-users.messages.pending_email_blocks_verification'), 'error');
        }

        if (!EmailService::isConfigured()) {
            return ActionResult::make()->toast(__('admin-users.messages.mail_off'), 'error');
        }

        try {
            template()->addNamespace('flute', path('app/Themes/standard/views'));
            $verificationToken = auth()->createVerificationToken($user)->rawToken;
            email()->sendTemplate(
                $user->email,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm/' . $verificationToken),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (AccountNotVerifiedException) {
            return ActionResult::make()->toast(__('def.too_many_requests'), 'error');
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(__('def.unknown_error'), 'error');
        }

        return ActionResult::make()->toast(__('admin-users.messages.verification_sent'), 'success');
    }
}
