<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\ThemeFallbackResolver;
use Flute\Tests\Support\FluteTestCase;

final class ThemeFallbackResolverTest extends FluteTestCase
{
    public function test_theme_parent_cache_is_scoped_by_base_path(): void
    {
        $firstBase = $this->makeThemeTree('first-parent');
        $secondBase = $this->makeThemeTree('second-parent');

        ThemeFallbackResolver::clearCache();

        self::assertSame('first-parent', ThemeFallbackResolver::getParentTheme('child', $firstBase));
        self::assertSame('second-parent', ThemeFallbackResolver::getParentTheme('child', $secondBase));
    }

    public function test_theme_hierarchy_stops_on_circular_extends_and_keeps_standard_fallback(): void
    {
        $base = $this->tempBasePath();

        $this->writeThemeJson($base, 'child', 'parent');
        $this->writeThemeJson($base, 'parent', 'child');

        ThemeFallbackResolver::clearCache();

        self::assertSame(
            ['child', 'parent', 'standard'],
            ThemeFallbackResolver::getThemeHierarchy('child', 'standard', $base),
        );
    }

    public function test_parent_key_is_accepted_as_extends_alias(): void
    {
        $base = $this->tempBasePath();

        $this->writeFile($base . 'Themes/child/theme.json', json_encode(['parent' => 'aliased-parent']));

        ThemeFallbackResolver::clearCache();

        self::assertSame('aliased-parent', ThemeFallbackResolver::getParentTheme('child', $base));
    }

    public function test_theme_hierarchy_walks_multi_level_chain(): void
    {
        $base = $this->tempBasePath();

        $this->writeThemeJson($base, 'child', 'middle');
        $this->writeFile($base . 'Themes/middle/theme.json', json_encode(['parent' => 'root-theme']));
        $this->writeFile($base . 'Themes/root-theme/theme.json', json_encode([]));

        ThemeFallbackResolver::clearCache();

        self::assertSame(
            ['child', 'middle', 'root-theme', 'standard'],
            ThemeFallbackResolver::getThemeHierarchy('child', 'standard', $base),
        );
    }

    public function test_theme_hierarchy_ignores_malformed_extends_values(): void
    {
        $base = $this->tempBasePath();

        $this->writeFile($base . 'Themes/child/theme.json', json_encode(['extends' => ['parent']]));

        ThemeFallbackResolver::clearCache();

        self::assertNull(ThemeFallbackResolver::getParentTheme('child', $base));
        self::assertSame(['child', 'standard'], ThemeFallbackResolver::getThemeHierarchy('child', 'standard', $base));
    }

    private function makeThemeTree(string $parent): string
    {
        $base = $this->tempBasePath();
        $this->writeThemeJson($base, 'child', $parent);

        return $base;
    }

    private function tempBasePath(): string
    {
        $base =
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-theme-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        mkdir($base . 'Themes/child/views', 0o777, true);

        return str_replace('\\', '/', $base);
    }

    private function writeThemeJson(string $base, string $theme, string $parent): void
    {
        $this->writeFile($base . 'Themes/' . $theme . '/theme.json', json_encode(['extends' => $parent]));
    }

    private function writeFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        file_put_contents($path, $content);
    }
}
