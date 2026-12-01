<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Template\ThemeFallbackResolver;
use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Core\Theme\ThemeTranslations;
use Flute\Tests\Support\FluteTestCase;

final class ThemeTranslationsTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir() . '/flute-theme-lang-' . bin2hex(random_bytes(4)) . '/';
        ThemeFallbackResolver::clearCache();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
        ThemeFallbackResolver::clearCache();
        parent::tearDown();
    }

    public function test_child_overrides_parent_and_keeps_the_rest(): void
    {
        $this->theme('base', null, ['en' => ['play' => 'Play', 'open' => 'Opening :page']]);
        $this->theme('child', 'base', ['en' => ['play' => 'Start']]);

        $files = ThemeTranslations::files('child', 'en', $this->base);

        self::assertSame(['play' => 'Start', 'open' => 'Opening :page'], ThemeTranslations::texts($files));
    }

    public function test_a_locale_no_theme_ships_has_no_files(): void
    {
        $this->theme('base', null, ['en' => ['play' => 'Play']]);

        self::assertSame([], ThemeTranslations::files('base', 'de', $this->base));
        self::assertSame([], ThemeTranslations::files('base', '../en', $this->base));
    }

    public function test_a_broken_file_is_skipped_whole(): void
    {
        $this->theme('base', null, ['en' => ['play' => 'Play']]);
        $this->theme('child', 'base', ['en' => ['play' => 'Start', 'count' => 3]]);

        self::assertSame(
            ['play' => 'Play'],
            ThemeTranslations::texts(ThemeTranslations::files('child', 'en', $this->base)),
        );
    }

    public function test_parse_refuses_what_is_not_flat_text(): void
    {
        self::assertSame([], ThemeTranslations::parse('{"a": "b", "c.d": "e"}')[1]);
        self::assertNotSame([], ThemeTranslations::parse('["a"]')[1]);
        self::assertNotSame([], ThemeTranslations::parse('{"a": {"b": "c"}}')[1]);
        self::assertNotSame([], ThemeTranslations::parse('{"a b": "c"}')[1]);
        self::assertNotSame([], ThemeTranslations::parse('not json')[1]);
        self::assertNotSame(
            [],
            ThemeTranslations::parse('{"a": "' . str_repeat('x', ThemeTranslations::MAX_BYTES) . '"}')[1],
        );
    }

    public function test_lint_checks_lang_files_and_their_names(): void
    {
        self::assertSame([], ThemeLint::issuesOf('lang/en.json', '{"play": "Play"}'));
        self::assertNotSame([], ThemeLint::issuesOf('lang/en.json', '{"play": 1}'));
        self::assertNotSame([], ThemeLint::issuesOf('lang/en/def.json', '{"play": "Play"}'));
        self::assertSame([], ThemeLint::issuesOf('presets/skin/a.json', '{"play": 1}'));
    }

    /** @param array<string, array<string, mixed>> $lang */
    private function theme(string $key, ?string $parent, array $lang): void
    {
        $dir = $this->base . "Themes/{$key}";
        @mkdir($dir . '/lang', 0o777, true);
        $manifest = $parent === null ? ['name' => $key] : ['name' => $key, 'extends' => $parent];
        file_put_contents($dir . '/theme.json', (string) json_encode($manifest));

        foreach ($lang as $locale => $texts) {
            file_put_contents("{$dir}/lang/{$locale}.json", (string) json_encode($texts));
        }
    }
}
