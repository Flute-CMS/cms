<?php

declare(strict_types = 1);

namespace Flute\Core\Support\IconPacks;

use Closure;

/**
 * Keeps only what the rules allow; any violation refuses the whole manifest and the pack works by file names alone.
 */
final class IconPackManifest
{
    public const FILE = 'pack.json';

    public const FORMATS = ['webp', 'png', 'jpg', 'jpeg', 'gif', 'svg'];

    public const MAX_ITEMS = 500;

    private const MAX_BYTES = 65536;

    private const KEY = '/^[a-zA-Z0-9_\-]{1,32}$/';

    /**
     * The manifest of a kind without rules of its own:
     * `{name, format, icons: [{key, title?, file?}], preview?, v?, author?}`.
     *
     * @return array<string, mixed>|null the manifest in its stored shape, null when refused
     */
    public static function parse(string $json): ?array
    {
        $raw = self::decode($json);
        $format = $raw['format'] ?? null;
        $name = self::text($raw['name'] ?? null);
        $icons = $raw === null ? null : self::items($raw['icons'] ?? [], is_string($format) ? $format : '');
        $meta = $raw === null ? null : self::meta($raw);

        if ($name === null || $icons === null || $icons === [] || $meta === null || !self::isFormat($format)) {
            return null;
        }

        return ['name' => $name, 'icons' => $icons, 'format' => $format] + $meta;
    }

    /** @return array<array-key, mixed>|null */
    public static function decode(string $json): ?array
    {
        $raw = strlen($json) <= self::MAX_BYTES ? json_decode($json, true) : null;

        return is_array($raw) ? $raw : null;
    }

    public static function isFormat(mixed $format): bool
    {
        return in_array($format, self::FORMATS, true);
    }

    /**
     * @param (Closure(array<array-key, mixed> $raw, array{key: string, title: string|array<string, string>|null, file: ?string} $item): ?array<string, mixed>)|null $each
     *        adds a kind's own fields to an item; null refuses the manifest
     * @return list<array<string, mixed>>|null
     */
    public static function items(mixed $raw, string $format, ?Closure $each = null): ?array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > self::MAX_ITEMS) {
            return null;
        }

        $out = [];

        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                return null;
            }

            $key = is_string($entry['key'] ?? null) || is_int($entry['key'] ?? null) ? (string) $entry['key'] : '';
            $file = $entry['file'] ?? null;
            $title = isset($entry['title']) ? self::text($entry['title']) : null;

            if (
                preg_match(self::KEY, $key) !== 1
                || isset($out[$key])
                || isset($entry['title']) && $title === null
                || $file !== null && ( !is_string($file) || !self::isFile($file) )
            ) {
                return null;
            }

            $item = [
                'key' => $key,
                'title' => $title,
                'file' => $file ?? ( $format !== '' ? $key . '.' . $format : null ),
            ];
            $item = $each === null ? $item : $each($entry, $item);

            if ($item === null) {
                return null;
            }

            $out[$key] = $item;
        }

        return array_values($out);
    }

    /**
     * `preview`, `v`, `author` — the optional fields every kind shares.
     *
     * @param array<array-key, mixed> $raw
     * @return array<string, string>|null null when the preview is not a plain file name
     */
    public static function meta(array $raw): ?array
    {
        $out = [];

        if (isset($raw['preview'])) {
            if (!is_string($raw['preview']) || !self::isFile($raw['preview'])) {
                return null;
            }

            $out['preview'] = $raw['preview'];
        }

        foreach (['v', 'author'] as $field) {
            if (isset($raw[$field]) && is_scalar($raw[$field]) && self::isPlain((string) $raw[$field])) {
                $out[$field] = (string) $raw[$field];
            }
        }

        return $out;
    }

    /**
     * A name or a title: one string, or a `locale => string` map.
     *
     * @return string|array<string, string>|null
     */
    public static function text(mixed $value): string|array|null
    {
        if (is_string($value)) {
            return self::isPlain($value) ? $value : null;
        }

        if (!is_array($value) || $value === []) {
            return null;
        }

        foreach ($value as $locale => $text) {
            if (
                !is_string($locale)
                || preg_match('/^[a-z]{2,3}$/', $locale) !== 1
                || !is_string($text)
                || !self::isPlain($text)
            ) {
                return null;
            }
        }

        return $value;
    }

    public static function isPlain(string $text): bool
    {
        return trim($text) !== '' && mb_strlen($text) <= 100 && !str_contains($text, '://');
    }

    public static function isFile(string $name): bool
    {
        return preg_match('/^[a-zA-Z0-9_\-]{1,64}\.(' . implode('|', self::FORMATS) . ')$/', $name) === 1;
    }
}
