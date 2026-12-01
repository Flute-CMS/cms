<?php

declare(strict_types = 1);

namespace Flute\Core\Support\IconPacks;

use Closure;
use InvalidArgumentException;

/**
 * One kind of icon packs: where its packs live under `public/`, what an archive may carry, who manages them.
 */
final class IconPackKind
{
    public readonly string $dir;

    /**
     * @param string $key cache and registry name, e.g. `ranks`
     * @param string $permission who may upload and delete packs of this kind
     * @param string|null $dir directory under `public/`; `assets/img/<key>` when omitted
     * @param list<string> $formats image extensions an archive may carry
     * @param list<string> $builtin packs shipped with the code: never deleted
     * @param string $list manifest field that lists the icons
     * @param (Closure(string $json): ?array<string, mixed>)|null $manifest the kind's own `pack.json` reader
     * @param (Closure(array<string, mixed> $manifest): bool)|null $allowsNoFiles a manifest that needs no images
     * @param (Closure(string $pack): int)|null $usage how many records use the pack; a used pack is not deleted
     */
    public function __construct(
        public readonly string $key,
        public readonly string $permission,
        ?string $dir = null,
        public readonly array $formats = IconPackManifest::FORMATS,
        public readonly array $builtin = [],
        public readonly int $maxArchiveMb = 20,
        public readonly int $maxFiles = 2000,
        public readonly int $maxSvgBytes = 1024 * 1024,
        public readonly string $list = 'icons',
        public readonly ?Closure $manifest = null,
        public readonly ?Closure $allowsNoFiles = null,
        public readonly ?Closure $usage = null,
    ) {
        $this->dir = trim($dir ?? 'assets/img/' . $key, '/');

        if (
            preg_match('/^[a-z][a-z0-9_]{0,31}$/', $key) !== 1
            || preg_match('#^[a-zA-Z0-9_\-]+(/[a-zA-Z0-9_\-]+)*$#', $this->dir) !== 1
            || $formats === []
            || array_diff($formats, IconPackManifest::FORMATS) !== []
        ) {
            throw new InvalidArgumentException('Invalid icon pack kind: ' . $key);
        }
    }

    public function path(string $pack = ''): string
    {
        return path('public/' . $this->dir . ( $pack === '' ? '' : '/' . $pack ));
    }

    public function cacheKey(string $pack): string
    {
        return $this->key . '.pack.v1.' . $pack;
    }

    public function isBuiltin(string $pack): bool
    {
        return in_array(strtolower($pack), array_map(strtolower(...), $this->builtin), true);
    }
}
