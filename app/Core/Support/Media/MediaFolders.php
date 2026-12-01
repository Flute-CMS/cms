<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

/**
 * Folders of the media library. They group files for the picker only: the bytes stay in one directory,
 * so moving a file never changes its public URL.
 */
final class MediaFolders
{
    public const NAME_MAX = 60;

    public const DEPTH_MAX = 5;

    public const COUNT_MAX = 300;

    private readonly JsonStore $store;

    public function __construct(string $file)
    {
        $this->store = new JsonStore($file);
    }

    /** @return list<string> paths like "Servers/CS2", every parent before its children */
    public function all(): array
    {
        return $this->read()['folders'];
    }

    /** @return array<string, string> file name => folder path; files in the root are absent */
    public function files(): array
    {
        return $this->read()['files'];
    }

    public function of(string $name): string
    {
        return $this->files()[$name] ?? '';
    }

    /** The path itself when such a folder exists, the root otherwise. */
    public function known(string $path): string
    {
        return in_array($path, $this->all(), true) ? $path : '';
    }

    public static function contains(string $parent, string $path): bool
    {
        return $parent === '' || $path === $parent || str_starts_with($path, $parent . '/');
    }

    /** @return string path of the new folder */
    public function create(string $parent, string $name): string
    {
        $name = self::name($name);

        return $this->change(static function (array &$data) use ($parent, $name): string {
            self::mustExist($data['folders'], $parent);
            $path = ltrim($parent . '/' . $name, '/');

            if (substr_count($path, '/') >= self::DEPTH_MAX) {
                throw new MediaException('media.errors.folder_depth', params: ['max' => self::DEPTH_MAX]);
            }

            if (count($data['folders']) >= self::COUNT_MAX) {
                throw new MediaException('media.errors.folder_count', params: ['max' => self::COUNT_MAX]);
            }

            self::mustBeFree($data['folders'], $path);
            $data['folders'][] = $path;

            return $path;
        });
    }

    /** @return string the new path */
    public function rename(string $path, string $name): string
    {
        $name = self::name($name);

        return $this->change(static function (array &$data) use ($path, $name): string {
            self::mustExist($data['folders'], $path, false);
            $next = ltrim(self::parent($path) . '/' . $name, '/');

            if ($next === $path) {
                return $path;
            }

            self::mustBeFree(array_values(array_diff($data['folders'], [$path])), $next);
            $moved = static fn(string $at): string => self::contains($path, $at)
                ? $next . substr($at, strlen($path))
                : $at;
            $data['folders'] = array_map($moved, $data['folders']);
            $data['files'] = array_map($moved, $data['files']);

            return $next;
        });
    }

    /**
     * Removes the folder with its subfolders; the files move to the parent, none is deleted.
     *
     * @return string path of the parent
     */
    public function delete(string $path): string
    {
        return $this->change(static function (array &$data) use ($path): string {
            self::mustExist($data['folders'], $path, false);
            $parent = self::parent($path);
            $data['folders'] = array_values(array_filter(
                $data['folders'],
                static fn(string $at): bool => !self::contains($path, $at),
            ));
            $data['files'] = array_filter(
                array_map(static fn(string $at): string => self::contains($path, $at) ? $parent : $at, $data['files']),
                static fn(string $at): bool => $at !== '',
            );

            return $parent;
        });
    }

    /** @param list<string> $names */
    public function put(array $names, string $path): void
    {
        $this->change(static function (array &$data) use ($names, $path): string {
            self::mustExist($data['folders'], $path);

            foreach ($names as $name) {
                unset($data['files'][$name]);

                if ($path !== '') {
                    $data['files'][$name] = $path;
                }
            }

            return $path;
        });
    }

    public function forget(string $name): void
    {
        if ($this->of($name) !== '') {
            $this->put([$name], '');
        }
    }

    private static function parent(string $path): string
    {
        $cut = strrpos($path, '/');

        return $cut === false ? '' : substr($path, 0, $cut);
    }

    private static function name(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $name));

        if (
            $name === ''
            || mb_strlen($name) > self::NAME_MAX
            || str_contains($name, '/')
            || str_contains($name, '\\')
        ) {
            throw new MediaException('media.errors.folder_name', params: ['max' => self::NAME_MAX]);
        }

        return $name;
    }

    /** @param list<string> $folders */
    private static function mustExist(array $folders, string $path, bool $root = true): void
    {
        if ($path === '' ? !$root : !in_array($path, $folders, true)) {
            throw new MediaException('media.errors.folder_missing', [], 404);
        }
    }

    /** @param list<string> $folders */
    private static function mustBeFree(array $folders, string $path): void
    {
        $taken = array_map(static fn(string $at): string => mb_strtolower($at), $folders);

        if (in_array(mb_strtolower($path), $taken, true)) {
            throw new MediaException('media.errors.folder_exists', [], 409);
        }
    }

    /** @return array{folders: list<string>, files: array<string, string>} */
    private function read(): array
    {
        return \Flute\Core\Support\RequestMemo::remember(
            'media.folders',
            $this->store->file,
            fn(): array => $this->clean($this->store->read()),
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array{folders: list<string>, files: array<string, string>}
     */
    private function clean(array $raw): array
    {
        $folders = array_values(array_filter((array) ( $raw['folders'] ?? [] ), is_string(...)));
        usort($folders, strnatcasecmp(...));
        $files = [];

        foreach ((array) ( $raw['files'] ?? [] ) as $name => $path) {
            if (is_string($path) && in_array($path, $folders, true)) {
                $files[(string) $name] = $path;
            }
        }

        return ['folders' => $folders, 'files' => $files];
    }

    /** @param callable(array{folders: list<string>, files: array<string, string>}): string $edit takes the data by reference */
    private function change(callable $edit): string
    {
        $result = '';

        try {
            $this->store->write(function () use ($edit, &$result): array {
                $data = $this->clean($this->store->read());
                $result = $edit($data);

                return $data;
            });
        } finally {
            \Flute\Core\Support\RequestMemo::forget('media.folders', $this->store->file);
        }

        return $result;
    }
}
