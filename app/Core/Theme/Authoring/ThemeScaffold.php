<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

use Flute\Core\Theme\ThemeManager;

/**
 * A child of `standard` that changes nothing yet: its stylesheet imports the parent bundle first, so core styles keep working.
 */
final class ThemeScaffold
{
    public const KEY_PATTERN = '/^[a-z][a-z0-9-]{1,31}$/';

    public const PARENT = ThemeManager::DEFAULT_THEME;

    /** The theme's own partials, imported after the parent bundle in this order. */
    public const PARTIALS = ['tokens', 'background', 'header', 'buttons', 'hero', 'cards', 'footer', 'overrides'];

    /** Token scopes and the selectors that beat the site's colour and skin layers. */
    private const SCOPES = [
        'root' => 'html:root',
        'dark' => "html:root[data-theme='dark']",
        'light' => "html:root[data-theme='light']",
    ];

    /**
     * @return array<string, string> path relative to the site root => contents
     *
     * @param array{tokens?: array<string, mixed>, fonts?: list<mixed>, styles?: string, frame?: array<string, mixed>} $look the first
     *        iteration in one go: `tokens` per scope (root, dark, light) → _tokens.scss, `fonts` families → theme.json
     *        `fonts` and the files under assets/fonts/ ({@see ThemeFontDownload}), `styles` (SCSS) → _overrides.scss
     *
     * @throws \InvalidArgumentException a key that is taken, reserved or malformed, or a font that could not be had
     */
    public static function files(
        string $key,
        string $name,
        string $description = '',
        array $look = [],
        ?ThemeFontDownload $download = null,
    ): array {
        self::assertKey($key);

        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');

        if ($name === '' || mb_strlen($name) > 60) {
            throw new \InvalidArgumentException('the theme name must be 1–60 characters');
        }

        $manifest = [
            'name' => $name,
            'version' => '1.0.0',
            'author' => 'Flute AI',
            'description' => mb_substr(trim($description), 0, 200),
            'extends' => self::PARENT,
        ];

        // Entries are validated where they are read (FrameSchema): a bad one is dropped, never guessed.
        $frame = array_filter(
            is_array($look['frame'] ?? null) ? $look['frame'] : [],
            static fn(mixed $entry, mixed $key): bool => is_string($key) && is_array($entry),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($frame !== []) {
            $manifest['frame'] = $frame;
        }

        $base = 'app/Themes/' . $key . '/';
        $families = is_array($look['fonts'] ?? null) ? $look['fonts'] : [];
        [$fonts, $fontFiles] = $families === []
            ? [[], []]
            : ( $download ?? new ThemeFontDownload() )->entries($base, $families);

        if ($fonts !== []) {
            $manifest['fonts'] = $fonts;
        }

        $parentBundle = 'Themes/' . self::PARENT . '/assets/sass/app';

        $files = [
            $base . 'theme.json' => self::manifest($manifest),
            $base . 'assets/sass/app.scss' =>
                "@import '{$parentBundle}';\n\n"
                    . implode('', array_map(static fn(string $p): string => "@import 'theme/{$p}';\n", self::PARTIALS)),
            $base . 'assets/sass/theme/_tokens.scss' => self::tokens(
                is_array($look['tokens'] ?? null) ? $look['tokens'] : [],
            ),
        ];

        // One small file per area: a model with a capped reply fills them one call at a time.
        foreach (array_slice(self::PARTIALS, 1) as $partial) {
            $files[$base . "assets/sass/theme/_{$partial}.scss"] = '';
        }

        $files[$base . 'assets/sass/theme/_overrides.scss'] = self::styles((string) ( $look['styles'] ?? '' ));

        return $files + $fontFiles;
    }

    /** @param array<array-key, mixed> $scopes */
    public static function tokens(array $scopes): string
    {
        $out = [];

        foreach (self::SCOPES as $scope => $selector) {
            $lines = [];

            foreach (is_array($scopes[$scope] ?? null) ? $scopes[$scope] : [] as $name => $value) {
                $name = '--' . ltrim((string) $name, '-');
                $value = trim(str_replace(['{', '}', ';', '<', '>'], '', (string) $value));

                if (preg_match('/^--[a-z0-9-]{1,48}$/', $name) !== 1 || $value === '' || mb_strlen($value) > 300) {
                    throw new \InvalidArgumentException(
                        "token {$name}: a CSS custom property and a value (≤ 300 chars)",
                    );
                }

                // !important: site colour settings arrive as inline custom properties on <html>; the draft palette must win.
                $value = trim(str_ireplace('!important', '', $value));
                $lines[] = "    {$name}: {$value} !important;";
            }

            $out[] = $selector . " {\n" . implode("\n", $lines) . ( $lines === [] ? '' : "\n" ) . "}\n";
        }

        return implode("\n", $out);
    }

    private static function styles(string $styles): string
    {
        if (strlen($styles) > 60_000) {
            throw new \InvalidArgumentException('styles: at most 60 KB — split it into partials with code_write');
        }

        return $styles === '' ? '' : rtrim($styles) . "\n";
    }

    /**
     * The `fonts` of a theme that already exists: its theme.json with the new entries and the files they name.
     *
     * @param array<array-key, mixed> $families
     * @return array<string, string> path relative to the site root => contents; empty when no family is given
     *
     * @throws \InvalidArgumentException
     */
    public static function fonts(string $base, array $families, ?ThemeFontDownload $download = null): array
    {
        if ($families === []) {
            return [];
        }

        $manifest = json_decode((string) @file_get_contents(path($base . 'theme.json')), true);
        $manifest = is_array($manifest) ? $manifest : [];
        $kept = is_array($manifest['fonts'] ?? null) ? $manifest['fonts'] : [];
        [$manifest['fonts'], $files] = ( $download ?? new ThemeFontDownload() )->entries($base, $families, $kept);

        return [$base . 'theme.json' => self::manifest($manifest)] + $files;
    }

    private static function manifest(array $manifest): string
    {
        return (
            (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }

    /** @throws \InvalidArgumentException */
    public static function assertKey(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException(
                "'{$key}' is not a usable theme key: 2–32 characters, lowercase latin letters, digits and dashes, starting with a letter",
            );
        }

        if ($key === self::PARENT || is_dir(path('app/Themes/' . $key))) {
            throw new \InvalidArgumentException("a theme '{$key}' already exists — pick another key");
        }
    }
}
