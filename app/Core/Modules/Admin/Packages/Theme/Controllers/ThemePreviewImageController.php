<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Controllers;

use Flute\Admin\Packages\Theme\Support\ThemePreviewImage;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The picture a theme ships as `preview.webp` in its folder, for the Themes screen cards.
 *
 * @mago-ignore analysis:non-existent-class-constant,non-existent-class,non-existent-method,mixed-method-access
 */
final class ThemePreviewImageController extends BaseController
{
    public function show(string $key): Response
    {
        $file = ThemePreviewImage::file($key);

        if ($file === null) {
            return response()->json(['error' => __('admin-theme.messages.not_found')], 404);
        }

        $response = new BinaryFileResponse($file);
        $response->headers->set('Content-Type', 'image/webp');
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }
}
