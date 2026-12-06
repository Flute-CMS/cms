<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Controllers;

use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Hands an admin the archive the export action has just built: a file body cannot ride the action wire.
 * The file goes away once sent, so the one-time token in the link opens nothing afterwards.
 */
final class UserDataExportController extends BaseController
{
    public function download(): Response
    {
        $id = (int) request()->input('user');
        $token = (string) request()->input('token');
        $path = GdprPaths::exportFile($id, $token);

        if ($id <= 0 || preg_match('/^[a-zA-Z0-9]{16,64}$/', $token) !== 1 || !is_file($path)) {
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
