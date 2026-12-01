<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts;

use Flute\Core\Modules\Studio\Skin\SkinCompiler;

/**
 * The faces the current theme and its parents declare in theme.json `fonts`, served from the site: the theme's
 * font files are copied to `public/assets/fonts/themes/<theme>/` next to a stylesheet of their `@font-face` rules,
 * rebuilt when a manifest or a file is newer than it.
 */
final class ThemeFonts
{
    public const SHEET = 'fonts.css';

    public function __construct(
        private readonly FontRegistry $registry = new FontRegistry(),
        private readonly ?string $publicRoot = null,
    ) {
    }

    /** Never throws: the error page renders through it too. */
    public static function link(): string
    {
        try {
            return ( new self() )->tag();
        } catch (\Throwable $e) {
            logs('templates')->warning('Theme fonts not linked: ' . $e->getMessage());

            return '';
        }
    }

    /** `<link>` to the stylesheet, or '' when no theme of the current hierarchy declares fonts. */
    public function tag(): string
    {
        $manifests = $this->registry->themeManifests();
        $entries = $this->entries($manifests);
        $theme = basename(dirname((string) end($manifests)));

        if ($entries === [] || preg_match('/^[A-Za-z0-9_-]+$/', $theme) !== 1) {
            return '';
        }

        $relative = FontRegistry::THEME_DIRECTORY . '/' . $theme . '/' . self::SHEET;
        $sheet = $this->root() . '/' . $relative;
        $faces = $this->faces();

        $missing = array_filter($faces, fn(array $face): bool => !is_file($this->root() . (string) $face['url']));

        if ($missing !== [] || !$this->isFresh($sheet, [...$manifests, ...array_column($faces, 'file')])) {
            $this->publish($sheet, $faces, $entries);
        }

        $href = (string) url($relative) . '?v=' . (int) filemtime($sheet);

        return '<link rel="stylesheet" href="' . htmlspecialchars($href, ENT_QUOTES) . '">';
    }

    /** @return list<array<array-key, mixed>> every `fonts` entry of the hierarchy */
    private function entries(array $manifests): array
    {
        $entries = [];

        foreach ($manifests as $manifest) {
            $data = json_decode((string) @file_get_contents((string) $manifest), true);

            foreach (is_array($data['fonts'] ?? null) ? $data['fonts'] : [] as $entry) {
                if (is_array($entry)) {
                    $entries[] = $entry;
                }
            }
        }

        return $entries;
    }

    /** @return list<array<array-key, mixed>> */
    private function faces(): array
    {
        $faces = [];

        foreach ($this->registry->themeFamilies() as $family) {
            array_push($faces, ...$family['faces']);
        }

        return $faces;
    }

    private function isFresh(string $sheet, array $sources): bool
    {
        $built = is_file($sheet) ? (int) filemtime($sheet) : 0;

        foreach ($sources as $source) {
            if ((int) @filemtime((string) $source) >= $built) {
                return false;
            }
        }

        return $built > 0;
    }

    private function publish(string $sheet, array $faces, array $entries): void
    {
        foreach ($faces as $face) {
            $this->put($this->root() . (string) $face['url'], (string) file_get_contents((string) $face['file']));
        }

        $css = ( new SkinCompiler(fonts: $this->registry) )->catalog([
            ...array_values($this->registry->themeFamilies()),
            ...$this->referenced($entries),
        ]);

        $this->put($sheet, $css);
    }

    /** An entry without files names a family the site already has, bundled or uploaded. */
    private function referenced(array $entries): array
    {
        $families = [];

        foreach ($entries as $entry) {
            $family = empty($entry['files']) && is_string($entry['family'] ?? null)
                ? $this->registry->match($entry['family'])
                : null;

            if (
                $family !== null
                && $family['available']
                && in_array($family['source'], [FontRegistry::SOURCE_CORE, FontRegistry::SOURCE_USER], true)
            ) {
                $families[(string) $family['slug']] = $family;
            }
        }

        return array_values($families);
    }

    private function put(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException("cannot create {$directory}");
        }

        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, $contents) === false || !rename($temporary, $path)) {
            @unlink($temporary);

            throw new \RuntimeException("cannot write {$path}");
        }
    }

    private function root(): string
    {
        return rtrim(str_replace('\\', '/', $this->publicRoot ?? public_path('')), '/');
    }
}
