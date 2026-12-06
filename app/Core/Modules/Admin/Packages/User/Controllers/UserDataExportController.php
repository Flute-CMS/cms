<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Controllers;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Hands an admin the archive the export action has just built: a file body cannot ride the action wire.
 * Only the session that ran the action can take it, once: a token read elsewhere (the audit log, a user's own
 * export) opens nothing, and the file goes away once sent.
 */
final class UserDataExportController extends BaseController
{
    public const SESSION = 'admin.user_data_export';

    public function download(): Response
    {
        $id = (int) request()->input('user');
        $token = (string) request()->input('token');
        $issued = session()->get(self::SESSION);
        $user = $id > 0 ? User::findByPK($id) : null;

        if (!is_string($issued) || !hash_equals($issued, $id . ':' . $token) || $user === null) {
            return $this->error(__('def.page_not_found'), 404);
        }
        session()->remove(self::SESSION);
        app(AdminAuthorization::class)->authorizeRecord($user, 'users.edit', 'admin.users');

        $path = GdprPaths::exportFile($id, $token);
        if (!is_file($path)) {
            return $this->error(__('def.page_not_found'), 404);
        }

        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'user-' . $id . '-data-' . date('Y-m-d') . '.json',
        );

        return $response->deleteFileAfterSend();
    }
}
