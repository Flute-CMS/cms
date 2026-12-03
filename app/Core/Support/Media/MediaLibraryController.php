<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\MediaLibrary;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/**
 * JSON API of the media library picker, shared by the admin image fields and the Studio pickers.
 * Gate: admin or a Studio editor ({@see MediaLibrary::allowed()}), checked here because `can:a,b` means all of them.
 * Registered by the core router, not the admin panel, since Studio editors need these routes too.
 */
final class MediaLibraryController extends BaseController
{
    public function __construct(
        private readonly MediaLibrary $library,
    ) {
    }

    #[Get('/admin/api/media', name: 'media.index', middleware: ['auth'])]
    public function index(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => $this->library->list(array_filter(
            [
                'q' => (string) $request->input('q', ''),
                'type' => (string) $request->input('type', 'all'),
                'ext' => self::accept($request),
                'sort' => (string) $request->input('sort', 'new'),
                'usage' => (string) $request->input('usage', 'all'),
                'page' => max(1, (int) $request->input('page', 1)),
                'folder' => $request->input('folder') === null ? null : (string) $request->input('folder'),
            ],
            static fn(mixed $value): bool => $value !== null,
        )));
    }

    #[Get('/admin/api/media/item', name: 'media.item', middleware: ['auth'])]
    public function show(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => ['item' => $this->library->item((string) $request->input('name', ''))]);
    }

    #[Post('/admin/api/media', name: 'media.upload', middleware: ['auth', 'csrf'])]
    public function upload(FluteRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): array {
            $url = trim((string) $request->input('url', ''));

            $folder = (string) $request->input('folder', '');

            if ($url !== '') {
                return ['item' => $this->library->uploadFromUrl($url, self::accept($request), $folder)];
            }

            return ['item' => $this->library->upload(self::file($request), self::accept($request), $folder)];
        });
    }

    #[Post('/admin/api/media/replace', name: 'media.replace', middleware: ['auth', 'csrf'])]
    public function replace(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => [
            'item' => $this->library->replace((string) $request->input('name', ''), self::file($request)),
        ]);
    }

    #[Post('/admin/api/media/meta', name: 'media.meta', middleware: ['auth', 'csrf'])]
    public function meta(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => [
            'item' => $this->library->saveMeta(
                (string) $request->input('name', ''),
                (string) $request->input('alt', ''),
                (string) $request->input('title', ''),
            ),
        ]);
    }

    #[Post('/admin/api/media/focus', name: 'media.focus', middleware: ['auth', 'csrf'])]
    public function focus(FluteRequest $request): JsonResponse
    {
        $focus = array_map('trim', explode(',', (string) $request->input('focus', '')));

        return $this->guard(fn(): array => [
            'item' => $this->library->saveFocus((string) $request->input('name', ''), $focus),
        ]);
    }

    #[Post('/admin/api/media/crop', name: 'media.crop', middleware: ['auth', 'csrf'])]
    public function crop(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => [
            'item' => $this->library->crop(
                (string) $request->input('name', ''),
                (int) $request->input('x', 0),
                (int) $request->input('y', 0),
                (int) $request->input('width', 0),
                (int) $request->input('height', 0),
            ),
        ]);
    }

    #[Post('/admin/api/media/delete', name: 'media.delete', middleware: ['auth', 'csrf'])]
    public function delete(FluteRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): array {
            $this->library->delete((string) $request->input('name', ''));

            return ['deleted' => true];
        });
    }

    #[Get('/admin/api/media/folders', name: 'media.folders', middleware: ['auth'])]
    public function folders(FluteRequest $request): JsonResponse
    {
        return $this->guard(fn(): array => $this->library->folderTree($this->library->folders->of((string) $request->input(
            'of',
            '',
        ))));
    }

    #[Post('/admin/api/media/folders', name: 'media.folder', middleware: ['auth', 'csrf'])]
    public function folder(FluteRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): array {
            $folders = $this->library->folders;
            $path = (string) $request->input('path', '');
            $name = (string) $request->input('name', '');
            $at = match ((string) $request->input('do', '')) {
                'create' => $folders->create($path, $name),
                'rename' => $folders->rename($path, $name),
                'delete' => $folders->delete($path),
                default => throw new MediaException('media.errors.folder_missing', [], 404),
            };

            return $this->library->folderTree($at);
        });
    }

    #[Post('/admin/api/media/move', name: 'media.move', middleware: ['auth', 'csrf'])]
    public function move(FluteRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): array {
            $names = array_filter(explode(',', (string) $request->input('names', '')));
            $this->library->move(array_values($names), (string) $request->input('folder', ''));

            return $this->library->folderTree();
        });
    }

    /** @param callable(): array $work */
    private function guard(callable $work): JsonResponse
    {
        if (!user()->isLoggedIn()) {
            return $this->json(['success' => false, 'message' => __('def.access_denied')], 401);
        }

        if (!MediaLibrary::allowed()) {
            return $this->json(['success' => false, 'message' => __('def.access_denied')], 403);
        }

        try {
            return $this->json(['success' => true] + $work());
        } catch (MediaException $e) {
            return $this->json([
                'success' => false,
                'message' => __('admin.' . $e->getMessage(), $e->params + ['max' => MediaLibrary::MAX_MB]),
                'usage' => $e->usage,
            ], $e->status);
        } catch (Throwable $e) {
            logs()->error('Media library: ' . $e->getMessage());

            return $this->json(['success' => false, 'message' => __('def.upload_error')], 500);
        }
    }

    /** @mago-ignore analysis:non-existent-class-like,mixed-assignment,invalid-return-statement — Symfony and Cycle are outside the analyser's view */
    private static function file(FluteRequest $request): UploadedFile
    {
        $file = $request->files->get('file');

        if (!$file instanceof UploadedFile) {
            throw new MediaException('media.errors.invalid');
        }

        return $file;
    }

    /** @return list<string> */
    private static function accept(FluteRequest $request): array
    {
        $raw = strtolower((string) $request->input('accept', ''));
        $list = array_filter(array_map('trim', explode(',', $raw)));

        return array_values(array_intersect($list, MediaLibrary::IMAGE_EXTENSIONS));
    }
}
