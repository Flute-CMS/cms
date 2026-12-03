<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Downloads;

use Flute\Core\Database\Entities\User;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Files a «Download» block hands out: kept outside `public/` under a random id (the name the owner uploaded is
 * metadata only), served through a signed link that lives an hour. Replacing a block's file is audited.
 */
final class PrivateFiles
{
    public const AUDIT_ENTITY = 'sections.download';
    private const TTL = 3600;

    /** ponytail: replaced files stay on disk (an older published version may still link them); sweep by age if disk ever matters. */
    public function store(User $by, ?UploadedFile $file, string $replaces = ''): array
    {
        if ($file === null || !$file->isValid()) {
            throw new InvalidArgumentException((string) __('sections.catalog.download.invalid'));
        }
        $max = max(1, (int) config('app.download_max_mb', 100));
        if ($file->getSize() > ( $max * 1024 * 1024 )) {
            throw new InvalidArgumentException((string) __('sections.catalog.download.too_big', ['mb' => $max]));
        }
        $id = bin2hex(random_bytes(16));
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0o750, true) && !is_dir($dir)) { // @: a concurrent upload may create it first
            throw new InvalidArgumentException((string) __('sections.catalog.download.invalid'));
        }
        $name = self::safeName((string) $file->getClientOriginalName());
        $meta = [
            'name' => $name,
            'size' => (int) $file->getSize(),
            'mime' => (string) ( $file->getMimeType() ?: 'application/octet-stream' ),
            'sha256' => (string) hash_file('sha256', (string) $file->getPathname()),
            'by' => $by->id,
            'at' => date(DATE_ATOM),
        ];
        $file->move($dir, $id);
        file_put_contents($dir . '/' . $id . '.json', (string) json_encode($meta, JSON_UNESCAPED_UNICODE));

        $old = self::valid($replaces) ? $this->meta($replaces) : null;
        app(\Flute\Core\Services\AuditLogService::class)->record(
            $old === null ? 'sections.download.uploaded' : 'sections.download.replaced',
            self::AUDIT_ENTITY,
            $id,
            ['name' => $name, 'size' => $meta['size'], 'sha256' => $meta['sha256']]
            + ( $old === null ? [] : ['replaces' => $replaces, 'replaces_name' => $old['name']] ),
            $by,
        );

        return ['id' => $id] + $meta;
    }

    /** @return ?array{name: string, size: int, mime: string, sha256: string, by: int, at: string} */
    public function meta(string $id): ?array
    {
        if (!self::valid($id) || !is_file(self::dir() . '/' . $id)) {
            return null;
        }
        $meta = json_decode((string) @file_get_contents(self::dir() . '/' . $id . '.json'), true); // @: a missing sidecar reads as none

        if (!is_array($meta)) {
            return null;
        }

        return [
            'name' => (string) ( $meta['name'] ?? 'file' ),
            'size' => (int) ( $meta['size'] ?? 0 ),
            'mime' => (string) ( $meta['mime'] ?? 'application/octet-stream' ),
            'sha256' => (string) ( $meta['sha256'] ?? '' ),
            'by' => (int) ( $meta['by'] ?? 0 ),
            'at' => (string) ( $meta['at'] ?? '' ),
        ];
    }

    public function path(string $id): ?string
    {
        return self::valid($id) && is_file(self::dir() . '/' . $id) ? self::dir() . '/' . $id : null;
    }

    /**
     * A link that opens the file for an hour (rounded, so a cached block keeps one link); `$members` = only for
     * a signed-in visitor, and the link says so under its signature.
     */
    public function link(string $id, bool $members = false): string
    {
        $until = ( intdiv(time(), self::TTL) + 2 ) * self::TTL;
        $who = $members ? 'm' : 'a';

        return (string) route('sections.download', [
            'token' => $id . '.' . $until . '.' . $who . '.' . self::sign($id, $until, $who),
        ]);
    }

    /** @return ?array{id: string, members: bool} a token that is genuine and not expired */
    public function open(string $token): ?array
    {
        $parts = explode('.', $token);
        if (
            count($parts) !== 4
            || !self::valid($parts[0])
            || !ctype_digit($parts[1])
            || (int) $parts[1] < time()
            || !in_array($parts[2], ['a', 'm'], true)
        ) {
            return null;
        }

        return (
            hash_equals(self::sign($parts[0], (int) $parts[1], $parts[2]), $parts[3])
                ? ['id' => $parts[0], 'members' => $parts[2] === 'm']
                : null
        );
    }

    public static function valid(string $id): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $id) === 1;
    }

    private static function sign(string $id, int $until, string $who): string
    {
        return substr(
            hash_hmac('sha256', 'download|' . $id . '|' . $until . '|' . $who, (string) config('app.key')),
            0,
            32,
        );
    }

    private static function dir(): string
    {
        return storage_path('app/private/downloads');
    }

    private static function safeName(string $name): string
    {
        $name = trim((string) preg_replace('/[^\pL\pN._ -]+/u', '_', basename($name)));

        return mb_substr($name === '' ? 'file' : $name, 0, 120);
    }
}
