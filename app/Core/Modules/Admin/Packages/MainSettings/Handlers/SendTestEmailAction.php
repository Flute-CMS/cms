<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

/**
 * Sends a test mail synchronously through the saved settings, so a wrong host or password fails here.
 */
final class SendTestEmailAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $to = (string) ( user()->getCurrentUser()->email ?? '' );

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ActionResult::make()->toast(__('admin-main-settings.mail_test.no_email'), 'error');
        }

        try {
            email()->send(
                $to,
                (string) __('admin-main-settings.mail_test.subject', ['name' => (string) config('app.name')]),
                '<p>' . e((string) __('admin-main-settings.mail_test.body')) . '</p>',
                sync: true,
            );
        } catch (Throwable $e) {
            return ActionResult::make()->toast(__('admin-main-settings.mail_test.failed', [
                'reason' => $e->getMessage(),
            ]), 'error');
        }

        return ActionResult::make()->toast(__('admin-main-settings.mail_test.sent', ['email' => $to]), 'success');
    }
}
