<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Closure;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Support\Media\ImageFile;
use Flute\Core\Support\Media\MediaException;
use Flute\Core\Support\Media\MediaFolders;
use Flute\Core\Support\Media\MediaMeta;
use Flute\Core\Support\Media\MediaUsage;
use Flute\Core\Support\Media\RemoteImage;
use Flute\Core\Support\Media\UploadWriter;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaLibrary
{
    public const ROOT = 'assets/uploads';

    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif'];

    /** What an upload may be (AVIF is listed, never produced: FileUploader re-encodes to these). */
    public const UPLOAD_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

    public const MAX_MB = 5;

    public const SVG_MAX_BYTES = 1048576;

    public const PAGE_SIZE = 40;

    public const TYPES = [
        'photo' => ['jpg', 'jpeg', 'png', 'avif'],
        'webp' => ['webp'],
        'svg' => ['svg'],
        'gif' => ['gif'],
    ];

    public const PERMISSIONS = ['admin', 'sections.edit', 'sections.theme'];

    private readonly string $dir;

    public readonly MediaFolders $folders;

    private readonly MediaMeta $meta;

    private readonly MediaUsage $usage;

    private readonly ?PublicFiles $files;

    private readonly UploadWriter $writer;

    /** @var Closure(string): string public URL of a path under public/ */
    private readonly Closure $url;

    /** @param (Closure(string): string)|null $url public URL builder, `url()` by default */
    public function __construct(
        private readonly FileUploader $uploader,
        ?string $dir = null,
        ?MediaMeta $meta = null,
        ?MediaUsage $usage = null,
        ?Closure $url = null,
        ?MediaFolders $folders = null,
    ) {
        $this->dir = rtrim($dir ?? (string) $uploader->getTargetDirectory(), '/');
        $this->meta = $meta ?? new MediaMeta(storage_path('app/media/meta.json'));
        $this->folders = $folders ?? new MediaFolders(storage_path('app/media/folders.json'));
        $this->usage = $usage ?? new MediaUsage(path('config'), db());
        $this->url = $url ?? static fn(string $path): string => (string) url($path);
        $this->files = $uploader->publicFiles();
        $this->writer = new UploadWriter($uploader);
    }

    /** @param (Closure(string): bool)|null $can permission check, the current user's by default */
    public static function allowed(?Closure $can = null): bool
    {
        $can ??= static fn(string $permission): bool => user()->can($permission);

        foreach (self::PERMISSIONS as $permission) {
            if ($can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A search or a filter looks through the subfolders too, plain browsing shows one folder.
     *
     * @param array{q?: string, type?: string, ext?: list<string>, sort?: string, usage?: string, folder?: string, page?: int} $filter
     * @return array{items: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    public function list(array $filter): array
    {
        $extensions = self::TYPES[$filter['type'] ?? ''] ?? self::IMAGE_EXTENSIONS;

        $accept = $filter['ext'] ?? [];

        if ($accept !== []) {
            $extensions = array_values(array_intersect($extensions, $accept));
        }

        $meta = $this->meta->all();
        $query = mb_strtolower(trim($filter['q'] ?? ''));
        $rows = array_filter(
            $this->scan($extensions),
            static fn(array $row): bool => $query === '' || str_contains(self::haystack($row['name'], $meta), $query),
        );

        $usage = $filter['usage'] ?? 'all';

        if (isset($filter['folder'])) {
            $folder = $this->folders->known($filter['folder']);
            $deep = $query !== '' || ( $filter['type'] ?? 'all' ) !== 'all' || $usage !== 'all';
            $places = $this->folders->files();
            $rows = array_filter($rows, static function (array $row) use ($folder, $deep, $places): bool {
                $place = $places[$row['name']] ?? '';

                return $deep ? MediaFolders::contains($folder, $place) : $place === $folder;
            });
        }

        if ($usage === 'used' || $usage === 'unused') {
            $index = $this->usage->index();
            $rows = array_filter(
                $rows,
                static fn(array $row): bool => isset($index[$row['name']]) === ( $usage === 'used' ),
            );
        }

        $rows = array_values($rows);
        usort($rows, static fn(array $a, array $b): int => match ($filter['sort'] ?? 'new') {
            'old' => $a['mtime'] <=> $b['mtime'],
            'name' => strnatcasecmp($a['name'], $b['name']),
            'size' => $b['size'] <=> $a['size'],
            default => $b['mtime'] <=> $a['mtime'],
        });

        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $filter['page'] ?? 1), $pages);

        $slice = array_slice($rows, ( $page - 1 ) * self::PAGE_SIZE, self::PAGE_SIZE);
        $items = array_map(fn(array $row): array => $this->describe($row['name'], false), $slice);

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** @return array<string, mixed> */
    public function item(string $name): array
    {
        return $this->describe($this->existing($name), true);
    }

    /**
     * @param list<string> $accept extensions the caller takes ([] = any image)
     * @return array<string, mixed>
     * @mago-ignore analysis:non-existent-class-like — Symfony is outside the analyser's view
     */
    public function upload(UploadedFile $file, array $accept = [], string $folder = ''): array
    {
        $hash = $file->isValid() ? (string) @sha1_file($file->getPathname()) : '';
        $same = $hash === '' ? null : $this->sameUpload($hash, $accept);

        if ($same !== null) {
            return ['duplicate' => true] + $this->describe($same, false);
        }

        $name = basename($this->writer->write($file, $accept));
        $this->usage->forget();

        if ($hash !== '') {
            $this->meta->setSource($name, $hash);
        }

        $folder = $this->folders->known($folder);

        if ($folder !== '') {
            $this->folders->put([$name], $folder);
        }

        return $this->describe($name, false);
    }

    /**
     * A file already in the library uploaded from exactly these bytes and of a type the field takes
     * (records of deleted files are skipped; another type goes through the normal type refusal).
     *
     * @param list<string> $accept
     */
    private function sameUpload(string $hash, array $accept): ?string
    {
        foreach ($this->meta->bySource($hash) as $name) {
            if (!UploadWriter::takes(self::extension($name), $accept)) {
                continue;
            }

            try {
                return $this->existing($name);
            } catch (MediaException) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param list<string> $accept
     * @return array<string, mixed>
     * @mago-ignore analysis:non-existent-class,no-value — Symfony is outside the analyser's view
     */
    public function uploadFromUrl(string $url, array $accept = [], string $folder = ''): array
    {
        $remote = RemoteImage::fetch($url, self::MAX_MB * 1024 * 1024);

        try {
            return $this->upload(
                new UploadedFile($remote['path'], $remote['name'], null, null, true),
                $accept,
                $folder,
            );
        } catch (MediaException $e) {
            throw $e->getMessage() === 'media.errors.invalid' ? new MediaException('media.errors.url_not_image') : $e;
        } finally {
            @unlink($remote['path']);
        }
    }

    /**
     * @return array<string, mixed>
     * @mago-ignore analysis:non-existent-class-like — Symfony is outside the analyser's view
     */
    public function replace(string $name, UploadedFile $file): array
    {
        $name = $this->existing($name);
        $old = self::extension($name);
        $hash = $file->isValid() ? (string) @sha1_file($file->getPathname()) : '';
        $fresh = basename($this->writer->write($file, [$old]));

        if (UploadWriter::family(self::extension($fresh)) !== UploadWriter::family($old)) {
            $this->uploader->removeUploadedFile(self::ROOT . '/' . $fresh);

            throw new MediaException('media.errors.replace_type');
        }

        $this->uploader->replaceUpload($fresh, $name);
        clearstatcache();
        $this->meta->setSource($name, $hash);

        return $this->describe($name, true);
    }

    /** @return array<string, mixed> */
    public function saveMeta(string $name, string $alt, string $title): array
    {
        $this->meta->set($this->existing($name), $alt, $title);

        return $this->describe($name, false);
    }

    /** @return array<string, mixed> */
    public function saveFocus(string $name, mixed $focus): array
    {
        $this->meta->setFocus($this->existing($name), $focus);

        return $this->describe($name, false);
    }

    /**
     * @return array<string, mixed>
     * @mago-ignore analysis:non-existent-class,no-value — Symfony is outside the analyser's view
     */
    public function crop(string $name, int $x, int $y, int $width, int $height): array
    {
        $name = $this->existing($name);
        $ext = self::extension($name);
        $local = is_file($this->dir . '/' . $name);
        $source = $local ? $this->dir . '/' . $name : $this->files?->download(self::ROOT . '/' . $name);
        if ($source === null) {
            throw new MediaException('media.errors.not_found', [], 404);
        }

        try {
            $tmp = ImageFile::crop($source, $ext, $x, $y, $width, $height);
        } finally {
            if (!$local) {
                @unlink($source);
            }
        }

        try {
            $item = $this->upload(
                new UploadedFile($tmp, 'crop.' . $ext, null, null, true),
                [$ext],
                $this->folders->of($name),
            );
        } finally {
            @unlink($tmp);
        }

        $meta = $this->meta->get($name);

        if ($meta['alt'] !== '' || $meta['title'] !== '') {
            $copy = (string) $item['name'];
            $this->meta->set($copy, $meta['alt'], $meta['title']);
            $item = $this->describe($copy, false);
        }

        return $item;
    }

    /** @param list<string> $names */
    public function move(array $names, string $folder): void
    {
        $this->folders->put(array_map($this->existing(...), $names), $folder);
    }

    /** @return array{path: string, folders: list<array{path: string, count: int}>} `count` covers the subfolders too */
    public function folderTree(string $path = ''): array
    {
        $names = array_flip(array_column($this->scan(self::IMAGE_EXTENSIONS), 'name'));
        $places = array_intersect_key($this->folders->files(), $names);

        return [
            'path' => $this->folders->known($path),
            'folders' => array_map(static fn(string $folder): array => [
                'path' => $folder,
                'count' => count(array_filter($places, static fn(string $place): bool => MediaFolders::contains(
                    $folder,
                    $place,
                ))),
            ], $this->folders->all()),
        ];
    }

    /** Refuses while anything still references the file (fresh scan, not the cache). */
    public function delete(string $name): void
    {
        $name = $this->existing($name);
        $usage = $this->usage->of($name, true);

        if ($usage !== []) {
            throw new MediaException('media.errors.in_use', $usage, 409);
        }

        $this->uploader->removeUploadedFile(self::ROOT . '/' . $name);
        $this->meta->forget($name);
        $this->folders->forget($name);
        $this->usage->forget();
    }

    /**
     * @param list<string> $extensions lower-case, without the dot
     * @return list<array{name: string, size: int, mtime: int}>
     */
    private function scan(array $extensions): array
    {
        $items = [];
        foreach ($this->files?->files(self::ROOT) ?? [] as $row) {
            $items[$row['name']] = $row;
        }
        foreach (is_dir($this->dir) ? ( scandir($this->dir) ?: [] ) : [] as $entry) {
            $path = $this->dir . DIRECTORY_SEPARATOR . $entry;
            if (is_file($path)) {
                $items[$entry] = ['name' => $entry, 'size' => (int) filesize($path), 'mtime' => (int) filemtime($path)];
            }
        }

        return array_values(array_filter($items, static fn(array $row): bool => in_array(
            self::extension((string) $row['name']),
            $extensions,
            true,
        )));
    }

    private function existing(string $name): string
    {
        if (
            $name === ''
            || $name !== basename($name)
            || preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1
            || !in_array(self::extension($name), self::IMAGE_EXTENSIONS, true)
            || !is_file($this->dir . '/' . $name) && !( $this->files?->exists(self::ROOT . '/' . $name) ?? false )
        ) {
            throw new MediaException('media.errors.not_found', [], 404);
        }

        return $name;
    }

    /** @return array<string, mixed> */
    private function describe(string $name, bool $withUsage): array
    {
        $path = $this->dir . '/' . $name;
        $ext = self::extension($name);
        $relative = self::ROOT . '/' . $name;
        $facts = is_file($path) ? null : $this->files?->facts($relative);
        $mtime = $facts['mtime'] ?? (int) @filemtime($path);
        [$width, $height] = $facts === null ? ImageFile::size($path, $ext) : [$facts['width'], $facts['height']];
        $meta = $this->meta->get($name);

        $item = [
            'name' => $name,
            'path' => $relative,
            'url' => ( $this->url )($relative),
            'thumb' => ( $this->url )($relative) . '?v=' . $mtime,
            'ext' => $ext,
            'size' => $facts['size'] ?? (int) @filesize($path),
            'mtime' => $mtime,
            'width' => $width,
            'height' => $height,
            'alt' => $meta['alt'],
            'title' => $meta['title'],
            'focus' => $meta['focus'],
            'folder' => $this->folders->of($name),
        ];

        if ($withUsage) {
            $item['usage'] = $this->usage->of($name);
        }

        return $item;
    }

    /** @param array<string, array{alt?: string, title?: string, focus?: array{0: float, 1: float}}> $meta */
    private static function haystack(string $name, array $meta): string
    {
        return mb_strtolower(implode(' ', [$name, $meta[$name]['title'] ?? '', $meta[$name]['alt'] ?? '']));
    }

    private static function extension(string $name): string
    {
        return mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }
}
