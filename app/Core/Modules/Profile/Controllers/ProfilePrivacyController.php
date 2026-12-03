<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Hands the signed-in user their own GDPR export. The file name embeds the
 * session user's id, so a token from someone else's link resolves to nothing.
 */
final class ProfilePrivacyController extends BaseController
{
    #[Get(
        uri: '/profile/privacy/export/{token}',
        name: 'profile.privacy.export',
        middleware: ['auth'],
        where: ['token' => '[a-zA-Z0-9]{16,64}'],
    )]
    public function download(string $token): Response
    {
        $userId = (int) user()->getCurrentUser()?->id;
        $path = GdprPaths::exportFile($userId, $token);

        if ($userId <= 0 || !is_file($path)) {
            return $this->error(__('def.page_not_found'), 404);
        }

        $response = response()->file($path, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'my-data-' . date('Y-m-d') . '.json',
        );

        return $response;
    }
}
