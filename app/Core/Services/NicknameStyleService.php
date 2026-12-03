<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Throwable;

/**
 * Styles combine with the user's name colour through `currentColor`: the renderer keeps setting `color`, a style
 * that wants its own fill uses `-webkit-text-fill-color`.
 */
final class NicknameStyleService
{
    private const CACHE_KEY = 'flute.cosmetics.nick_styles.v1';

    /** @var array<int, string>|null id => slug, active styles only */
    private static ?array $map = null;

    public static function classFor(int $styleId): string
    {
        $slug = self::map()[$styleId] ?? null;

        return $slug === null ? '' : 'nick-style nick-style--' . $slug;
    }

    public static function flushCache(): void
    {
        self::$map = null;

        try {
            cache()->delete(self::CACHE_KEY);
        } catch (Throwable $e) {
            logs()->warning('Nickname styles cache flush failed: ' . $e->getMessage());
        }
    }

    public static function stylesheetUrl(): ?string
    {
        $compiled = self::compiled();

        if ($compiled['css'] === '') {
            return null;
        }

        // The page waits for this sheet before it paints: a static file where public/ is writable, PHP otherwise.
        $file = 'assets/css/cache/nick-styles-' . $compiled['version'] . '.css';
        $path = \BASE_PATH . 'public/' . $file;
        if (is_file($path) || self::publish($path, $compiled['css'])) {
            return (string) url('/' . $file);
        }

        return (string) url('/cosmetics/nick-styles.css?v=' . $compiled['version']);
    }

    private static function publish(string $path, string $css): bool
    {
        $temp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (
            @file_put_contents($temp, str_replace("url('../", "url('../../../", $css)) !== false
            && @rename($temp, $path)
        ) {
            return true;
        }
        @unlink($temp);

        return false;
    }

    /** @return array{css: string, version: string} */
    public static function compiled(): array
    {
        try {
            $compiled = cache()->callback(self::CACHE_KEY, static fn(): array => self::compile(), 3600);
        } catch (Throwable) {
            $compiled = self::compile();
        }

        return (
            is_array($compiled) && is_string($compiled['css'] ?? null) && is_string($compiled['version'] ?? null)
                ? ['css' => $compiled['css'], 'version' => $compiled['version']]
                : ['css' => '', 'version' => '']
        );
    }

    /** @return array{css: string, version: string} */
    public static function compile(): array
    {
        try {
            $styles = NicknameStyle::query()->where('active', true)->orderBy('sort', 'ASC')->fetchAll();
        } catch (Throwable) {
            return ['css' => '', 'version' => ''];
        }

        $faces = [];
        $rules = '';

        foreach ($styles as $style) {
            $font = self::font($style->font);
            if ($font !== null) {
                if ($font['stylesheet'] !== null) {
                    $faces[$font['stylesheet']] = self::fontFaces($font['stylesheet']);
                }
                $rules .= '.nick-style--' . $style->slug . '{font-family:' . $font['stack'] . ';}';
            }

            $rules .= NicknameStyleCss::scope($style->css, $style->slug);
        }

        if ($rules === '') {
            return ['css' => '', 'version' => ''];
        }

        $css =
            implode('', $faces)
            . $rules
            . '@media (prefers-reduced-motion:reduce){.nick-style,.nick-style *,.nick-style::before,'
            . '.nick-style::after{animation:none!important;transition:none!important;}}';

        return ['css' => $css, 'version' => substr(md5($css), 0, 12)];
    }

    /**
     * The family's `@font-face` rules inline: an `@import` would be one more request the page waits for before it
     * paints. Font URLs are made relative to `/cosmetics/nick-styles.css`, the address this sheet is served at.
     */
    private static function fontFaces(string $stylesheet): string
    {
        $path = ltrim($stylesheet, '/');
        $css = @file_get_contents(\BASE_PATH . 'public/' . $path);
        if (!is_string($css) || $css === '') {
            return "@import url('../" . $path . "');";
        }

        $base = '../' . dirname($path) . '/';
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        return (string) preg_replace_callback(
            '~url\(\s*([\'"]?)(?![a-z][a-z0-9+.-]*:|/|#)([^\'")]+)\1\s*\)~i',
            static fn(array $m): string => "url('" . $base . $m[2] . "')",
            $css,
        );
    }

    /**
     * @return array<string, array{family: string, stack: string, stylesheet: ?string}>
     */
    public static function fonts(): array
    {
        $out = [];

        try {
            foreach (app(FontRegistry::class)->all() as $slug => $family) {
                if (in_array($family['source'], [FontRegistry::SOURCE_SYSTEM, FontRegistry::SOURCE_CORE], true)) {
                    $out[(string) $slug] = [
                        'family' => (string) $family['family'],
                        'stack' => (string) $family['stack'],
                        'stylesheet' => $family['stylesheet'] ?? null,
                    ];
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    public static function slugify(string $name): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));

        return substr($slug, 0, 48);
    }

    /** @return array{family: string, stack: string, stylesheet: ?string}|null */
    private static function font(?string $slug): ?array
    {
        return $slug === null || $slug === '' ? null : self::fonts()[$slug] ?? null;
    }

    /** @return array<int, string> */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        self::$map = [];

        try {
            foreach (NicknameStyle::query()->where('active', true)->fetchAll() as $style) {
                self::$map[$style->id] = $style->slug;
            }
        } catch (Throwable) {
            self::$map = [];
        }

        return self::$map;
    }
}
