<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Downloads;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/** The file of a «Download» block: uploaded from the Studio inspector, handed out by a signed link. */
final class DownloadController extends BaseController
{
    #[Route(
        uri: '/_studio/download-file',
        methods: ['POST'],
        name: 'sections.download.upload',
        middleware: ['csrf', 'can:sections.edit', 'throttle:ip,30,60'],
    )]
    public function upload(FluteRequest $request, PrivateFiles $files): Response
    {
        $user = user()->getCurrentUser();
        if ($user === null) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }
        $file = $request->files->get('file');
        try {
            $stored = $files->store(
                $user,
                $file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $file : null,
                (string) $request->request->get('replaces', ''),
            );
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 422);
        }

        return new JsonResponse(['id' => $stored['id'], 'name' => $stored['name'], 'size' => $stored['size']]);
    }

    #[Route(
        uri: '/download/{token}',
        methods: ['GET'],
        name: 'sections.download',
        where: ['token' => '[a-f0-9]{32}\.[0-9]{1,12}\.[am]\.[a-f0-9]{32}'],
        middleware: ['throttle:ip,60,60'],
    )]
    public function download(PrivateFiles $files, string $token): Response
    {
        $opened = $files->open($token);
        if ($opened !== null && $opened['members'] && user()->getCurrentUser() === null) {
            return $this->errors()->unauthorized();
        }
        $id = $opened['id'] ?? null;
        $path = $id === null ? null : $files->path($id);
        $meta = $id === null ? null : $files->meta($id);
        if ($path === null || $meta === null) {
            return $this->errors()->notFound();
        }
        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $meta['name'], 'download');
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
