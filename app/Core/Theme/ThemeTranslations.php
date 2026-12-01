<?php

declare(strict_types = 1);

namespace Flute\Core\Theme;

use Flute\Core\Template\ThemeFallbackResolver;

/**
 * A theme's own interface texts: `lang/<locale>.json` in its folder, a flat object of key => text,
 * read along `extends` with the child winning. Views reach them as `__('theme.<key>')`.
 */
final class ThemeTranslations
{
    public const DOMAIN = 'theme';

    public const MAX_BYTES = 65536;

    private const MAX_TEXT = 4000;

    private const KEY = '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,127}$/';

    private const LOCALE = '/^[a-z]{2,3}(?:[_-][A-Za-z]{2,4})?$/';

    /**
     * @param string $basePath the `app/` folder with a trailing slash; '' = this site's
     * @return list<string> the files that exist, parent theme first
     */
    public static function files(string $theme, string $locale, string $basePath = ''): array
    {
        if (preg_match(self::LOCALE, $locale) !== 1) {
            return [];
        }

        $base = $basePath !== '' ? $basePath : BASE_PATH . 'app/';
        $files = [];

        foreach (array_reverse(ThemeFallbackResolver::getThemeHierarchy($theme, 'standard', $basePath)) as $key) {
            $file = $base . "Themes/{$key}/lang/{$locale}.json";

            if (is_file($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * A file with any problem is skipped whole; theme_check reports it.
     *
     * @param list<string> $files parent first
     * @return array<string, string>
     */
    public static function texts(array $files): array
    {
        $texts = [];

        foreach ($files as $file) {
            [$own, $issues] = self::parse((string) @file_get_contents($file));

            if ($issues === []) {
                $texts = array_replace($texts, $own);
            }
        }

        return $texts;
    }

    /**
     * @param string $relative the path inside the theme folder
     * @return list<string>
     */
    public static function issues(string $relative, string $source): array
    {
        if (preg_match('#^lang/([^/]+)\.json$#', $relative, $m) !== 1 || preg_match(self::LOCALE, $m[1]) !== 1) {
            return ['a theme translation file is lang/<locale>.json, e.g. lang/en.json'];
        }

        return self::parse($source)[1];
    }

    /** @return array{0: array<string, string>, 1: list<string>} */
    public static function parse(string $source): array
    {
        if (strlen($source) > self::MAX_BYTES) {
            return [[], ['larger than ' . intdiv(self::MAX_BYTES, 1024) . ' KB']];
        }

        $data = json_decode($source, true);

        if (!is_array($data) || $data !== [] && array_is_list($data)) {
            return [[], ['not a JSON object of "key": "text" pairs']];
        }

        $texts = [];
        $issues = [];

        foreach ($data as $key => $text) {
            $key = (string) $key;

            if (preg_match(self::KEY, $key) !== 1) {
                $issues[] = "\"{$key}\": a key is letters, digits, _ . - (at most 128)";
            } elseif (!is_string($text)) {
                $issues[] = "\"{$key}\": the value must be a string";
            } elseif (mb_strlen($text) > self::MAX_TEXT) {
                $issues[] = "\"{$key}\": longer than " . self::MAX_TEXT . ' characters';
            } else {
                $texts[$key] = $text;
            }
        }

        return [$texts, $issues];
    }
}
