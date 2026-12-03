<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts;

use Flute\Core\Theme\ThemeManager;

final class FontRegistry
{
    public const SOURCE_SYSTEM = 'system';

    public const SOURCE_CORE = 'core';

    public const SOURCE_THEME = 'theme';

    public const SOURCE_USER = 'user';

    public const CORE_DIRECTORY = 'assets/fonts';

    public const USER_DIRECTORY = 'studio/fonts';

    public const PUBLIC_DIRECTORY = 'assets/fonts/studio';

    public const THEME_DIRECTORY = 'assets/fonts/themes';

    public const THEME_SOURCE = 'assets/fonts';

    public const META = 'meta.json';

    public const FALLBACK = 'system';

    public const STYLES = ['normal', 'italic'];

    public const WEIGHTS = ['100', '200', '300', '400', '500', '600', '700', '800', '900'];

    public const SYSTEM = [
        'system' => ['family' => 'system-ui', 'stack' => "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"],
        'serif' => ['family' => 'serif', 'stack' => "Georgia, 'Times New Roman', serif"],
        'mono' => ['family' => 'monospace', 'stack' => 'ui-monospace, Menlo, Consolas, monospace'],
    ];

    private ?string $coreDirectory;

    private ?string $userDirectory;

    private ?string $publicDirectory;

    private ?array $themeManifests;

    private ?array $families = null;

    public function __construct(
        ?string $coreDirectory = null,
        ?string $userDirectory = null,
        ?string $publicDirectory = null,
        ?array $themeManifests = null,
    ) {
        $this->coreDirectory = self::clean($coreDirectory);
        $this->userDirectory = self::clean($userDirectory);
        $this->publicDirectory = self::clean($publicDirectory);
        $this->themeManifests = $themeManifests;
    }

    public static function sanitizeFamily(string $family): string
    {
        $family = preg_replace('/[^\p{L}\p{N} -]+/u', ' ', trim($family)) ?? '';
        $family = preg_replace('/\s+/u', ' ', $family) ?? '';

        return trim(mb_substr($family, 0, 48));
    }

    public static function slug(string $family): string
    {
        $slug = strtolower(self::sanitizeFamily($family));
        $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';

        return trim($slug, '-');
    }

    public static function stack(string $family): string
    {
        $quoted = preg_match('/^[A-Za-z][A-Za-z0-9-]*$/', $family) === 1 ? $family : "'" . $family . "'";

        return $quoted . ', system-ui, sans-serif';
    }

    public function all(): array
    {
        if ($this->families !== null) {
            return $this->families;
        }

        $families = [];

        foreach (self::SYSTEM as $slug => $entry) {
            $families[(string) $slug] = $this->family(
                (string) $slug,
                (string) $entry['family'],
                self::SOURCE_SYSTEM,
                [],
                null,
                (string) $entry['stack'],
            );
        }

        foreach ([$this->core(), $this->themeFamilies(), $this->user()] as $group) {
            foreach ($group as $slug => $family) {
                $families[(string) $slug] = $family;
            }
        }

        return $this->families = $families;
    }

    public function has(string $slug): bool
    {
        return isset($this->all()[$slug]);
    }

    public function get(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }

    public function forget(): void
    {
        $this->families = null;
    }

    public function match(string $value): ?array
    {
        $name = trim(trim((string) explode(',', $value)[0]), " \t\n\r\0\x0B'\"");

        if ($name === '') {
            return null;
        }

        foreach ($this->all() as $family) {
            if (strcasecmp((string) $family['family'], $name) === 0) {
                return $family;
            }
        }

        return null;
    }

    public function resolve(string $value): array
    {
        $family = $this->match($value);

        if ($family === null || $family['available'] === true) {
            return ['value' => $value, 'family' => $family, 'missing' => null];
        }

        return [
            'value' => self::SYSTEM[self::FALLBACK]['stack'],
            'family' => null,
            'missing' => (string) $family['slug'],
        ];
    }

    public function coreDirectory(): string
    {
        return $this->coreDirectory ??= (string) self::clean(public_path(self::CORE_DIRECTORY));
    }

    public function userDirectory(): string
    {
        return $this->userDirectory ??= (string) self::clean(storage_path(self::USER_DIRECTORY));
    }

    public function publicDirectory(): string
    {
        return $this->publicDirectory ??= (string) self::clean(public_path(self::PUBLIC_DIRECTORY));
    }

    public function themeManifests(): array
    {
        if ($this->themeManifests !== null) {
            return $this->themeManifests;
        }

        $manager = app(ThemeManager::class);
        $theme = $manager->getCurrentTheme();
        $files = [];
        $seen = [];

        while (is_string($theme) && $theme !== '' && !isset($seen[$theme])) {
            $seen[$theme] = true;
            $files[] = path('app/Themes/' . $theme . '/theme.json');
            $parent = $manager->getThemeData($theme)['extends'] ?? null;
            $theme = is_string($parent) ? $parent : null;
        }

        return $this->themeManifests = array_reverse($files);
    }

    private function core(): array
    {
        $families = [];
        $buckets = [basename(self::PUBLIC_DIRECTORY), basename(self::THEME_DIRECTORY)];

        foreach (glob($this->coreDirectory() . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $slug = basename((string) $directory);
            $sheet = $directory . '/' . $slug . '.css';

            if (in_array($slug, $buckets, true) || !is_file($sheet)) {
                continue;
            }

            $families[$slug] = $this->family(
                $slug,
                $this->familyOf($sheet) ?? $slug,
                self::SOURCE_CORE,
                [],
                '/' . self::CORE_DIRECTORY . '/' . $slug . '/' . $slug . '.css',
            );
        }

        return $families;
    }

    /**
     * The families the current theme and its parents carry as files. An entry without `files` names one of the
     * site's own families and is not listed here.
     */
    public function themeFamilies(): array
    {
        $families = [];

        foreach ($this->themeManifests() as $manifest) {
            $data = $this->read((string) $manifest);
            $theme = basename(dirname((string) $manifest));

            foreach (is_array($data['fonts'] ?? null) ? $data['fonts'] : [] as $entry) {
                $family = is_array($entry) ? self::sanitizeFamily((string) ( $entry['family'] ?? '' )) : '';
                $slug = self::slug($family);

                if ($slug === '' || !is_array($entry['files'] ?? null) || $entry['files'] === []) {
                    continue;
                }

                $faces = [
                    ...( $families[$slug]['faces'] ?? [] ),
                    ...$this->themeFaces(dirname((string) $manifest), $theme, $entry),
                ];
                $families[$slug] = $this->family($slug, $family, self::SOURCE_THEME, $faces, null, null, $faces !== []);
            }
        }

        return $families;
    }

    /** One entry is one face, its files that face in other formats; an entry with a malformed range is dropped. */
    private function themeFaces(string $folder, string $theme, array $entry): array
    {
        $range = isset($entry['unicode-range']) ? self::unicodeRange((string) $entry['unicode-range']) : '';
        $faces = [];

        foreach ($range === null ? [] : $entry['files'] as $file) {
            $name = is_string($file) ? basename(str_replace('\\', '/', $file)) : '';
            $source = $folder . '/' . self::THEME_SOURCE . '/' . $name;

            // The file is copied into the public folder: only a font, and only one that really lies in the theme.
            if (
                preg_match('/\.woff2?$/i', $name) !== 1
                || realpath($source)
                    !== realpath($folder)
                        . str_replace('/', DIRECTORY_SEPARATOR, '/' . self::THEME_SOURCE . '/' . $name)
            ) {
                continue;
            }

            $faces[] =
                [
                    'weight' => self::weight((string) ( $entry['weight'] ?? '400' )),
                    'style' => self::style((string) ( $entry['style'] ?? 'normal' )),
                    'url' => '/' . self::THEME_DIRECTORY . '/' . $theme . '/' . $name,
                    'file' => $source,
                ] + ( $range === '' ? [] : ['unicode-range' => $range] );
        }

        return $faces;
    }

    private function user(): array
    {
        $families = [];

        foreach (glob($this->userDirectory() . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $slug = self::slug(basename((string) $directory));
            $meta = $this->read($directory . '/' . self::META);

            if ($slug === '' || $meta === null) {
                continue;
            }

            $family = self::sanitizeFamily((string) ( $meta['family'] ?? $slug ));
            [$faces, $available] = $this->userFaces($slug, $meta);
            $families[$slug] = $this->family(
                $slug,
                $family === '' ? $slug : $family,
                self::SOURCE_USER,
                $faces,
                null,
                null,
                $available,
            );
        }

        return $families;
    }

    private function userFaces(string $slug, array $meta): array
    {
        $faces = [];
        $available = true;

        foreach (is_array($meta['faces'] ?? null) ? $meta['faces'] : [] as $face) {
            if (!is_array($face) || !is_string($face['file'] ?? null)) {
                continue;
            }

            $file = basename(str_replace('\\', '/', $face['file']));

            if (!is_file($this->publicDirectory() . '/' . $slug . '/' . $file)) {
                $available = false;

                continue;
            }

            $faces[] = [
                'weight' => self::weight((string) ( $face['weight'] ?? '400' )),
                'style' => self::style((string) ( $face['style'] ?? 'normal' )),
                'url' => '/' . self::PUBLIC_DIRECTORY . '/' . $slug . '/' . $file,
            ];
        }

        return [$faces, $available && $faces !== []];
    }

    private function family(
        string $slug,
        string $family,
        string $source,
        array $faces,
        ?string $stylesheet,
        ?string $stack = null,
        bool $available = true,
    ): array {
        return [
            'slug' => $slug,
            'family' => $family,
            'source' => $source,
            'faces' => $available ? $faces : [],
            'stack' => $stack ?? self::stack($family),
            'stylesheet' => $available ? $stylesheet : null,
            'available' => $available,
        ];
    }

    private function familyOf(string $stylesheet): ?string
    {
        $css = (string) @file_get_contents($stylesheet, false, null, 0, 8192);

        if (preg_match('/font-family\s*:\s*([^;}]+)/i', $css, $matches) !== 1) {
            return null;
        }

        $name = self::sanitizeFamily(trim(trim($matches[1]), " \t\n\r'\""));

        return $name === '' ? null : $name;
    }

    private function read(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /** A weight or a range (`"400 800"`); anything else reads as 400. */
    public static function weight(string $weight): string
    {
        $weight = strtolower(trim($weight));
        $weight = ['normal' => '400', 'bold' => '700'][$weight] ?? $weight;

        if (
            preg_match('/^([1-9]\d{0,3}) ([1-9]\d{0,3})$/', $weight, $m) === 1
            && (int) $m[1] < (int) $m[2]
            && (int) $m[2] <= 1000
        ) {
            return $weight;
        }

        return in_array($weight, self::WEIGHTS, true) ? $weight : '400';
    }

    public static function unicodeRange(string $range): ?string
    {
        $range = trim($range);
        $item = 'U\+[0-9A-Fa-f?]{1,6}(?:-[0-9A-Fa-f]{1,6})?';

        return strlen($range) <= 2000 && preg_match('/^' . $item . '(?:\s*,\s*' . $item . ')*$/', $range) === 1
            ? $range
            : null;
    }

    private static function style(string $style): string
    {
        $style = strtolower(trim($style));

        return in_array($style, self::STYLES, true) ? $style : 'normal';
    }

    private static function clean(?string $path): ?string
    {
        return $path === null ? null : rtrim(str_replace('\\', '/', $path), '/');
    }
}
