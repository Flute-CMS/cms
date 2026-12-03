<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\ThemeLooks;
use Flute\Core\Theme\Events\ThemeActivated;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;

final class ThemeLooksTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/flute-theme-looks-' . bin2hex(random_bytes(4));

        foreach (['standard', 'game'] as $theme) {
            mkdir($this->root . '/' . $theme . '/presets/skin', 0o775, true);
            file_put_contents($this->root . '/' . $theme . '/presets/skin/neutral.json', '{"key":"flute.neutral"}');
        }
    }

    public function test_a_theme_with_its_own_base_shows_it_and_the_previous_look_comes_back(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $look = ['delta' => ['accent' => '#ff0000']];
        $layers->reset('theme', $look, $look, 0);
        $layers->write('theme', ['delta' => ['accent' => '#00ff00']], 1);
        $looks = $this->looks($layers);

        $looks->onActivated(new ThemeActivated('game', 'standard'));
        $looks->onActivated(new ThemeActivated('game', 'standard'));

        self::assertSame([], $layers->get('theme')['draft']);
        self::assertNull($layers->get('theme')['published']);
        self::assertNotContains('theme', $layers->dirty());

        $looks->onActivated(new ThemeActivated('standard', 'game'));

        self::assertSame(['delta' => ['accent' => '#00ff00']], $layers->get('theme')['draft']);
        self::assertSame($look, $layers->get('theme')['published']);
        self::assertContains('theme', $layers->dirty());
    }

    public function test_a_child_without_its_own_base_keeps_the_colours_of_the_site(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $look = ['delta' => ['accent' => '#ff0000']];
        $layers->reset('theme', $look, $look, 0);

        $this->looks($layers)->onActivated(new ThemeActivated('child', 'standard'));

        self::assertSame($look, $layers->get('theme')['published']);
    }

    private function looks(SiteLayers $layers): ThemeLooks
    {
        $themes = self::createStub(ThemeManager::class);
        $themes->method('getThemeData')->willReturnCallback(static fn(string $theme): array => (
            $theme === 'standard' ? [] : ['extends' => 'standard']
        ));

        return new ThemeLooks($layers, $themes, $this->root);
    }
}
