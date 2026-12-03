<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Controllers;

use Flute\Core\Support\BaseController;
use Flute\Core\Theme\ThemePreview;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * "Download theme": the theme folder as a ZIP the Themes screen can install again. Owner only (route).
 *
 * @mago-ignore analysis:non-existent-class-constant,non-existent-class,non-existent-method,mixed-method-access
 */
final class ThemeExportController extends BaseController
{
    public function export(string $key): Response
    {
        $root = path('app/Themes/' . $key);

        if (
            preg_match(ThemePreview::KEY_PATTERN, $key) !== 1
            || !is_file($root . '/theme.json')
            || !class_exists(\ZipArchive::class)
        ) {
            return response()->json(['error' => __('admin-theme.messages.not_found')], 404);
        }

        $file = tempnam(sys_get_temp_dir(), 'flute-theme-');
        $zip = new \ZipArchive();

        if ($file === false || $zip->open($file, \ZipArchive::OVERWRITE) !== true) {
            return response()->json(['error' => __('admin-theme.messages.not_found')], 500);
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $entry) {
            if ($entry instanceof \SplFileInfo && $entry->isFile() && !$entry->isLink()) {
                $zip->addFile($entry->getPathname(), $key . '/' . substr($entry->getPathname(), strlen($root) + 1));
            }
        }

        $zip->close();

        $response = new BinaryFileResponse($file);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $key . '.zip');
        $response->deleteFileAfterSend(true);
        $response->headers->set('Content-Type', 'application/zip');

        return $response;
    }
}
