<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use Flute\Core\Support\IconPacks\IconPack;
use Flute\Core\Support\IconPacks\IconPackException;
use Flute\Core\Support\IconPacks\IconPackKind;
use Flute\Core\Support\IconPacks\IconPackManifest;
use Flute\Core\Support\IconPacks\IconPackUpload;
use Flute\Core\Support\Media\UploadWriter;
use LogicException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use ZipArchive;

/**
 * Packs of images, one directory per pack under the kind's directory in `public/`, with an optional `pack.json`.
 * Reads go through the cache; a pack changes only by an uploaded archive or a deletion.
 */
final class IconPacks
{
    private const TTL = 3600;

    private const NAME = '/^[a-zA-Z0-9_\-]+$/';

    /** @var array<string, IconPackKind> */
    private array $kinds = [];

    public function __construct(
        private readonly FileUploader $uploader,
        private readonly Filesystem $files,
    ) {
    }

    public function register(IconPackKind $kind): void
    {
        $known = $this->kinds[$kind->key] ?? null;

        if ($known !== null && $known->dir !== $kind->dir) {
            throw new LogicException('Icon pack kind is already registered: ' . $kind->key);
        }

        $this->kinds[$kind->key] = $kind;
    }

    public function kind(string $key): ?IconPackKind
    {
        return $this->kinds[$key] ?? null;
    }

    public function find(IconPackKind|string $kind, string $pack): ?IconPack
    {
        $kind = $this->resolve($kind);

        if ($kind === null || preg_match(self::NAME, $pack) !== 1) {
            return null;
        }

        try {
            $data = cache()->get($kind->cacheKey($pack));

            if (!is_array($data)) {
                $data = $this->read($kind, $kind->path($pack));
                cache()->set($kind->cacheKey($pack), $data, self::TTL);
            }
        } catch (Throwable) {
            // Icons are drawn in every list: without the cache the pack is "files only".
            return null;
        }

        return $data['exists'] ?? false
            ? new IconPack($kind, $pack, $data['manifest'] ?? null, $data['files'] ?? [])
            : null;
    }

    /** @return list<IconPack> every pack of the kind, by directory name */
    public function all(IconPackKind|string $kind): array
    {
        $kind = $this->resolve($kind);

        if ($kind === null) {
            return [];
        }

        $names = array_map(basename(...), glob($kind->path() . '/*', GLOB_ONLYDIR) ?: []);
        natcasesort($names);

        return array_values(array_filter(array_map(fn(string $name): ?IconPack => $this->find($kind, $name), $names)));
    }

    /** Address of one icon; empty when the pack or the icon is not there. */
    public function url(IconPackKind|string $kind, string $pack, string|int $key): string
    {
        return $this->find($kind, $pack)?->url($key) ?? '';
    }

    /** Call after the pack's files change outside this class. */
    public function forget(IconPackKind|string $kind, string $pack): void
    {
        $kind = $this->resolve($kind);

        if ($kind !== null) {
            cache()->delete($kind->cacheKey($pack));
        }
    }

    /** How many records use the pack, by the kind's own count. */
    public function usage(IconPackKind|string $kind, string $pack): int
    {
        $usage = $this->resolve($kind)?->usage;

        return $usage === null ? 0 : max(0, $usage($pack));
    }

    /**
     * An SVG is kept only as the sanitizer leaves it; `pack.json` is kept only when it validates.
     *
     * @param string|null $name pack name; by default the archive's folder, else the archive's own name
     * @throws IconPackException
     */
    public function store(IconPackKind|string $kind, UploadedFile $zip, ?string $name = null): IconPackUpload
    {
        $kind = $this->resolve($kind) ?? throw new IconPackException(IconPackException::NOT_FOUND);
        $sanitized = in_array('svg', $kind->formats, true) ? ['svg'] : [];
        $archive = path('public/' . (string) $this->uploader->uploadZip($zip, $kind->maxArchiveMb, $sanitized));
        $temp = path('storage/app/temp_iconpack_' . bin2hex(random_bytes(8)));

        try {
            [$entries, $manifestEntry, $folder] = $this->entries($kind, $archive);
            $pack = self::sanitizeName($name ?? $folder ?? pathinfo($zip->getClientOriginalName(), PATHINFO_FILENAME));

            if ($pack === null || $entries === [] && $manifestEntry === null) {
                throw new IconPackException(IconPackException::NO_FILES);
            }

            $this->files->mkdir($temp, 0o755);
            $this->uploader->safeExtractZip($archive, $temp, [
                'max_entries' => $kind->maxFiles,
                'max_total_size' => 50 * 1024 * 1024,
                'reject_dangerous_extensions' => true,
                'sanitized_by_caller' => $sanitized,
            ]);

            $json = $manifestEntry !== null && is_file($temp . '/' . $manifestEntry)
                ? (string) file_get_contents($temp . '/' . $manifestEntry)
                : null;
            $manifest = $json === null ? null : $this->manifest($kind, $json);
            $stored = (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // What is stored must read back: the normalized form may outgrow the size the reader takes.
            if ($manifest !== null && $this->manifest($kind, $stored) === null) {
                $manifest = null;
            }

            $dest = $kind->path($pack);
            $fresh = !is_dir($dest);
            $this->files->mkdir($dest, 0o755);
            $done = 0;
            $skipped = 0;

            foreach ($entries as $entry) {
                if (is_file($temp . '/' . $entry)) {
                    $this->storeFile($kind, $temp . '/' . $entry, $dest . '/' . basename($entry))
                        ? $done++
                        : $skipped++;
                }
            }

            if (
                $done === 0
                && !( $manifest !== null && $kind->allowsNoFiles !== null && ( $kind->allowsNoFiles )($manifest) )
            ) {
                if ($fresh) {
                    $this->files->remove($dest);
                }

                throw new IconPackException(IconPackException::NO_FILES);
            }

            // The archive describes the whole pack: an older manifest never outlives it.
            if ($manifest !== null) {
                file_put_contents($dest . '/' . IconPackManifest::FILE, $stored);
            } else {
                $this->files->remove($dest . '/' . IconPackManifest::FILE);
            }

            $this->forget($kind, $pack);

            return new IconPackUpload(
                $pack,
                $done,
                $skipped,
                $manifest !== null ? 'ok' : ( $manifestEntry !== null ? 'invalid' : 'none' ),
            );
        } finally {
            $this->files->remove([$temp, $archive]);
        }
    }

    /**
     * @return int files removed
     * @throws IconPackException a built-in pack, a pack in use, a name that is not a pack
     */
    public function delete(IconPackKind|string $kind, string $pack): int
    {
        $kind = $this->resolve($kind) ?? throw new IconPackException(IconPackException::NOT_FOUND);

        if (preg_match(self::NAME, $pack) !== 1) {
            throw new IconPackException(IconPackException::BAD_NAME);
        }

        if ($kind->isBuiltin($pack)) {
            throw new IconPackException(IconPackException::BUILTIN);
        }

        $root = realpath($kind->path());
        $dir = realpath($kind->path($pack));

        // A link out of the kind's directory is not a pack of this kind.
        if ($root === false || $dir === false || !is_dir($dir) || dirname($dir) !== $root) {
            throw new IconPackException(IconPackException::NOT_FOUND);
        }

        $used = $this->usage($kind, $pack);

        if ($used > 0) {
            throw new IconPackException(IconPackException::IN_USE, $used);
        }

        $count = count(glob($dir . '/*') ?: []);
        $this->files->remove($dir);
        $this->forget($kind, $pack);

        return $count;
    }

    public static function sanitizeName(?string $name): ?string
    {
        $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $name);
        $name = trim((string) $name, "._- \t\n\r\0\x0B");

        return $name === '' ? null : $name;
    }

    private function resolve(IconPackKind|string $kind): ?IconPackKind
    {
        return is_string($kind) ? $this->kind($kind) : $kind;
    }

    /**
     * @return array{list<string>, ?string, ?string} image entries, the manifest entry, the folder they sit in
     * @throws IconPackException
     */
    private function entries(IconPackKind $kind, string $archive): array
    {
        $zip = new ZipArchive();

        if ($zip->open($archive) !== true) {
            throw new IconPackException(IconPackException::INVALID_ARCHIVE);
        }

        $images = [];
        $manifest = null;
        $folder = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);

            if (
                $entry === false
                || str_ends_with($entry, '/')
                || str_starts_with($entry, '__MACOSX')
                || str_starts_with(basename($entry), '.')
            ) {
                continue;
            }

            if (basename($entry) === IconPackManifest::FILE && substr_count($entry, '/') <= 1) {
                $manifest = $entry;

                continue;
            }

            if (!in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), $kind->formats, true)) {
                continue;
            }

            $parts = explode('/', $entry);

            if (count($parts) === 2) {
                $folder ??= $parts[0];
            }

            $images[] = $entry;
        }

        $zip->close();

        return [$images, $manifest, $folder];
    }

    /** @return array<string, mixed>|null */
    private function manifest(IconPackKind $kind, string $json): ?array
    {
        return $kind->manifest === null ? IconPackManifest::parse($json) : ( $kind->manifest )($json);
    }

    /**
     * An SVG is rewritten by the sanitizer (dropped when nothing safe is left); a raster is kept only re-encoded,
     * and only when its content is the type its name says.
     */
    private function storeFile(IconPackKind $kind, string $src, string $dest): bool
    {
        $extension = strtolower(pathinfo($src, PATHINFO_EXTENSION));

        if ($extension !== 'svg') {
            $file = new UploadedFile($src, basename($src), null, null, true);
            if (UploadWriter::family((string) $file->guessExtension()) !== UploadWriter::family($extension)) {
                return false;
            }

            try {
                $clean = $this->uploader->sanitizeImage($file, $kind->maxArchiveMb);
            } catch (Throwable) {
                return false;
            }

            return file_put_contents($dest, $clean) !== false;
        }

        if (filesize($src) > $kind->maxSvgBytes) {
            return false;
        }

        $clean = SvgSanitizer::clean((string) file_get_contents($src));

        return $clean !== '' && file_put_contents($dest, $clean) !== false;
    }

    /** @return array{exists: bool, manifest?: ?array<string, mixed>, files?: array<string, string>} */
    private function read(IconPackKind $kind, string $dir): array
    {
        if (!is_dir($dir)) {
            return ['exists' => false];
        }

        $manifest = is_file($dir . '/' . IconPackManifest::FILE)
            ? $this->manifest($kind, (string) file_get_contents($dir . '/' . IconPackManifest::FILE))
            : null;

        $files = [];

        // Later formats lose to earlier ones when an icon ships in several.
        foreach (array_reverse($kind->formats) as $format) {
            foreach (glob($dir . '/*.' . $format) ?: [] as $file) {
                $files[pathinfo($file, PATHINFO_FILENAME)] = basename($file);
            }
        }

        ksort($files, SORT_NATURAL);

        return ['exists' => true, 'manifest' => $manifest, 'files' => $manifest === null ? $files : []];
    }
}
