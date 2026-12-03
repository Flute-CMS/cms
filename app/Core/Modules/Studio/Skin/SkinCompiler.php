<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Modules\Studio\Decor\DecorCss;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Support\ProjectPath;

final class SkinCompiler
{
    public const FORMAT = 1;

    public const DIRECTORY = 'assets/theme';

    public const PREFIX = 'theme-';

    public const KEEP = 3;

    public const RETAIN_SECONDS = 3600;

    public const FONT_KEYS = ['font.body', 'font.display'];

    public const REASON_MISSING_FONT = 'missing_font';

    private ?string $directory;

    private ?FontRegistry $fonts;

    public function __construct(?string $directory = null, ?FontRegistry $fonts = null)
    {
        $this->directory = $directory === null ? null : rtrim(str_replace('\\', '/', $directory), '/');
        $this->fonts = $fonts;
    }

    public static function fileName(string $hash): string
    {
        return self::PREFIX . $hash . '.css';
    }

    public static function url(string $hash): string
    {
        return '/' . self::DIRECTORY . '/' . self::fileName($hash);
    }

    public function directory(): string
    {
        return $this->directory ??= self::root();
    }

    /**
     * Where Studio's public files are written and swept; a shared tree (test suites beside a dev server) names its own in STUDIO_ASSETS_DIRECTORY.
     */
    public static function root(): string
    {
        $own = (string) getenv('STUDIO_ASSETS_DIRECTORY');

        return $own !== ''
            ? ProjectPath::resolve($own)
            : rtrim(str_replace('\\', '/', public_path(self::DIRECTORY)), '/');
    }

    public function hash(array $values, array $decor = []): string
    {
        return $this->prepare($values, $decor)['hash'];
    }

    public function css(array $values, array $decor = []): string
    {
        return $this->prepare($values, $decor)['css'];
    }

    public function compile(array $values, array $decor = []): array
    {
        $bundle = $this->prepare($values, $decor);
        $hash = (string) $bundle['hash'];

        return [
            'hash' => $hash,
            'css' => $bundle['css'],
            'file' => self::fileName($hash),
            'url' => self::url($hash),
            'journal' => $bundle['journal'],
        ];
    }

    public function write(array $values, array $decor = []): array
    {
        $bundle = $this->prepare($values, $decor);
        $hash = (string) $bundle['hash'];
        $css = (string) $bundle['css'];
        $directory = $this->directory();

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create theme directory '{$directory}'.");
        }

        $path = $directory . '/' . self::fileName($hash);

        if (!is_file($path) || file_get_contents($path) !== $css) {
            $this->put($path, $css);
        }

        return [
            'hash' => $hash,
            'file' => self::fileName($hash),
            'url' => self::url($hash),
            'path' => $path,
            'pruned' => $this->prune($hash),
            'journal' => $bundle['journal'],
        ];
    }

    public function prune(string $currentHash = '', int $keep = self::KEEP): array
    {
        $files = glob($this->directory() . '/' . self::PREFIX . '*.css') ?: [];
        usort($files, static fn(string $a, string $b): int => (int) filemtime($b) <=> (int) filemtime($a));

        $current = $currentHash === '' ? '' : self::fileName($currentHash);
        $now = time();
        $pruned = [];
        $index = 0;

        foreach ($files as $file) {
            $index++;

            if ($index <= $keep || basename($file) === $current) {
                continue;
            }

            if (( $now - (int) filemtime($file) ) < self::RETAIN_SECONDS) {
                continue;
            }

            if (unlink($file)) {
                $pruned[] = basename($file);
            }
        }

        return $pruned;
    }

    private function prepare(array $values, array $decor = []): array
    {
        $canonical = SkinSchema::canonical($values);
        $journal = [];
        $fonts = '';

        if (array_intersect_key($canonical, array_flip(self::FONT_KEYS)) !== []) {
            $canonical = $this->resolveFonts($canonical, $journal);
            $fonts = $this->fontFaces($canonical);
        }

        return [
            'hash' => $this->digest($canonical, $fonts, $decor),
            'css' => $fonts . $this->emit($canonical) . DecorCss::rules($decor),
            'journal' => $journal,
        ];
    }

    private function resolveFonts(array $canonical, array &$journal): array
    {
        foreach (self::FONT_KEYS as $key) {
            if (!is_string($canonical[$key] ?? null)) {
                continue;
            }

            $resolved = $this->fonts()->resolve((string) $canonical[$key]);

            if ($resolved['missing'] !== null) {
                $journal[] = [
                    'key' => $key,
                    'reason' => self::REASON_MISSING_FONT,
                    'family' => (string) $resolved['missing'],
                    'fallback' => (string) $resolved['value'],
                ];
            }

            $canonical[$key] = (string) $resolved['value'];
        }

        return $canonical;
    }

    public function catalog(array $families): string
    {
        return $this->rules(array_values(array_filter($families, static fn($family): bool => is_array($family))));
    }

    private function fontFaces(array $canonical): string
    {
        $families = [];

        foreach (self::FONT_KEYS as $key) {
            $family = is_string($canonical[$key] ?? null) ? $this->fonts()->match($canonical[$key]) : null;

            if ($family !== null) {
                $families[] = $family;
            }
        }

        return $this->rules($families);
    }

    private function rules(array $families): string
    {
        $rules = [];

        foreach ($families as $family) {
            $sheet = is_string($family['stylesheet'] ?? null) ? $this->safeUrl($family['stylesheet']) : null;

            if ($sheet !== null) {
                $rules[$sheet] = '@import url("' . $sheet . '");';
            }

            foreach (is_array($family['faces'] ?? null) ? $family['faces'] : [] as $face) {
                $rule = is_array($face) ? $this->face((string) $family['family'], $face) : null;

                if ($rule !== null) {
                    $rules[(string) $face['url']] = $rule;
                }
            }
        }

        uasort(
            $rules,
            static fn(string $a, string $b): int => (
                (int) str_starts_with($b, '@import') <=> (int) str_starts_with($a, '@import')
            ),
        );

        return $rules === [] ? '' : implode("\n", $rules) . "\n";
    }

    private function face(string $family, array $face): ?string
    {
        $url = $this->safeUrl((string) ( $face['url'] ?? '' ));
        $name = FontRegistry::sanitizeFamily($family);
        $range = isset($face['unicode-range']) ? FontRegistry::unicodeRange((string) $face['unicode-range']) : '';

        if ($url === null || $name === '' || $range === null || str_ends_with($url, '.css')) {
            return null;
        }

        return (
            "@font-face{font-family:'"
            . $name
            . "'"
            . ';font-style:'
            . ( (string) ( $face['style'] ?? 'normal' ) === 'italic' ? 'italic' : 'normal' )
            . ';font-weight:'
            . FontRegistry::weight((string) ( $face['weight'] ?? '' ))
            . ';font-display:swap'
            . ';src:url("'
            . $url
            . '") format("'
            . ( str_ends_with($url, '.woff2') ? 'woff2' : 'woff' )
            . '")'
            . ( $range === '' ? '' : ';unicode-range:' . $range )
            . '}'
        );
    }

    private function safeUrl(string $url): ?string
    {
        return preg_match('#^/[A-Za-z0-9._/-]+\.(css|woff2?)$#', $url) === 1 && !str_contains($url, '..') ? $url : null;
    }

    private function fonts(): FontRegistry
    {
        return $this->fonts ??= new FontRegistry();
    }

    private function emit(array $canonical): string
    {
        $root = [];
        $schemes = array_fill_keys(SkinSchema::SCHEMES, []);

        foreach ($canonical as $rawKey => $value) {
            $key = (string) $rawKey;

            if (!SkinSchema::isBranch($value)) {
                $root = array_merge($root, SkinCss::of($key, $value));

                continue;
            }

            foreach ($value as $scheme => $schemeValue) {
                $schemes[(string) $scheme] = array_merge($schemes[(string) $scheme], SkinCss::of($key, $schemeValue));
            }
        }

        $css = '';

        if ($root !== []) {
            // `:root[data-theme]` too: the theme's own stylesheet sets tokens per scheme, and a value
            // meant for both schemes must win over it like a per-scheme one does (same specificity, later).
            $css .= ':root,:root[data-theme]{' . SkinCss::block($root) . "}\n";
        }

        foreach ($schemes as $scheme => $declarations) {
            if ($declarations !== []) {
                $css .= ':root[data-theme="' . $scheme . '"]{' . SkinCss::block($declarations) . "}\n";
            }
        }

        if (SkinCss::paintsBackground($canonical)) {
            $css .= SkinCss::BODY_RULE . "\n";
        }

        if (array_key_exists('motion', $canonical) && $canonical['motion'] !== 'none') {
            $css .= SkinCss::REDUCED_MOTION . "\n";
        }

        return $css;
    }

    private function digest(array $canonical, string $fonts = '', array $decor = []): string
    {
        $payload = ['format' => self::FORMAT, 'values' => $canonical];

        if ($fonts !== '') {
            $payload['fonts'] = $fonts;
        }

        if ($decor !== []) {
            $payload['decor'] = $decor;
        }

        return substr(
            hash(
                'sha256',
                (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ),
            0,
            16,
        );
    }

    private function put(string $path, string $css): void
    {
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, $css, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write theme file '{$path}'.");
        }

        if (!rename($temporary, $path)) {
            unlink($temporary);

            throw new \RuntimeException("Unable to publish theme file '{$path}'.");
        }
    }
}
