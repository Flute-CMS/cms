<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\MimeTypes;

final class ModuleFileController extends BaseController
{
    #[Route(uri: '/module-files/{module}/{path}', methods: ['GET', 'HEAD'], name: 'module-files', where: [
        'module' => '[A-Za-z][A-Za-z0-9_]*',
        'path' => '[A-Za-z0-9_./-]+',
    ])]
    public function __invoke(string $module, string $path, ModuleManager $modules, ModuleRemoteFiles $files): Response
    {
        $local = $modules->getActive()->has($module) && $files->isServed($module, $path)
            ? $files->path($module, $path)
            : null;
        if ($local === null) {
            return $this->errors()->notFound();
        }

        $types = MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION));
        // The extension's first type is not always the media one: mp4 lists application/mp4 first.
        $type = current(preg_grep('~^(image|video|audio|font)/~', $types) ?: [])
        ?: $types[0] ?? 'application/octet-stream';

        $response = new BinaryFileResponse($local);
        $response->headers->set('Content-Type', $type);
        // The address carries the file's hash (ModuleRemoteFiles::url): a new version is a new address.
        $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
