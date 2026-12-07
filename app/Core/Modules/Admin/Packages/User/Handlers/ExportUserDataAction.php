<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Controllers\UserDataExportController;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\Support\GdprPaths;

/**
 * GDPR export of the displayed user's data, downloaded at once. Per-record authorization runs upstream (descriptor guard).
 */
final class ExportUserDataAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $token = bin2hex(random_bytes(16));
        GdprPaths::ensureExportDir();
        // Built right here so the admin gets the file now, not a queue run later; the job audits it as well.
        app(ExportUserDataJob::class)->handle(['user_id' => $user->id, 'token' => $token]);
        session()->set(UserDataExportController::SESSION, $user->id . ':' . $token);

        return ActionResult::make()
            ->redirect(
                url('/admin/users/data-export?' . http_build_query(['user' => $user->id, 'token' => $token]))->get(),
            )
            ->withDedicatedAudit();
    }
}
