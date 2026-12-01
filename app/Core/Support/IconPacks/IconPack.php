<?php

declare(strict_types = 1);

namespace Flute\Core\Support\IconPacks;

/**
 * One pack, read-only: names and images of its icons. A pack without
 * `pack.json` is just its files — the file name is the icon key.
 */
final class IconPack
{
    /**
     * @param array<string, mixed>|null $manifest
     * @param array<string, string> $files icon key => file name, for a pack without a manifest
     */
    public function __construct(
        public readonly IconPackKind $kind,
        public readonly string $pack,
        public readonly ?array $manifest,
        private readonly array $files,
    ) {
    }

    public function name(): string
    {
        return $this->manifest === null ? $this->pack : (string) transValue($this->manifest['name']);
    }

    public function isBuiltin(): bool
    {
        return $this->kind->isBuiltin($this->pack);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(
            strval(...),
            $this->manifest === null
                ? array_keys($this->files)
                : array_column($this->manifest[$this->kind->list] ?? [], 'key'),
        );
    }

    /** @return array<string, mixed>|null the icon as the manifest describes it */
    public function item(string|int $key): ?array
    {
        foreach ($this->manifest[$this->kind->list] ?? [] as $item) {
            if ($item['key'] === (string) $key) {
                return $item;
            }
        }

        return null;
    }

    public function title(string|int $key): ?string
    {
        $title = $this->item($key)['title'] ?? null;

        return $title === null ? null : (string) transValue($title);
    }

    /** Address of the icon's image; empty for an icon the pack does not have. */
    public function url(string|int $key): string
    {
        $file = $this->manifest === null ? $this->files[(string) $key] ?? null : $this->item($key)['file'] ?? null;

        return $file === null ? '' : (string) asset($this->kind->dir . '/' . $this->pack . '/' . $file);
    }

    /** @return list<array{key: string, title: ?string, url: string}> */
    public function all(): array
    {
        return array_map(fn(string $key): array => [
            'key' => $key,
            'title' => $this->title($key),
            'url' => $this->url($key),
        ], $this->keys());
    }
}
