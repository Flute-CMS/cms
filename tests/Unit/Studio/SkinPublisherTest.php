<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorRegistry;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;
use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class SkinPublisherTest extends FluteTestCase
{
    private string $child;

    protected function setUp(): void
    {
        $this->child = sys_get_temp_dir() . '/flute-skin-publisher-' . bin2hex(random_bytes(4));
        mkdir($this->child . '/presets/skin', 0o775, true);
        file_put_contents(
            $this->child . '/presets/skin/neutral.json',
            (string) json_encode([
                'key' => PresetRegistry::FALLBACK,
                'version' => '1.0.0',
                'values' => ['accent' => '#3c8527'],
            ]),
        );
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->child . '/presets/skin/*') ?: []);
        rmdir($this->child . '/presets/skin');
        rmdir($this->child . '/presets');
        rmdir($this->child);
    }

    public function test_a_layer_sealed_under_one_theme_is_sealed_again_under_a_theme_with_its_own_base(): void
    {
        $layer = ['base' => ['preset' => PresetRegistry::FALLBACK, 'version' => '1.0.0'], 'delta' => []];
        $standard = $this->publisher('standard', [self::projectPath('app/Themes/standard')]);
        $game = $this->publisher('game', [self::projectPath('app/Themes/standard'), $this->child]);

        $sealed = $standard->seal($layer);

        self::assertSame('standard', $sealed[SkinPublisher::THEME_KEY]);
        self::assertSame($sealed, $standard->current($sealed));

        $current = $game->current($sealed);

        self::assertSame('game', $current[SkinPublisher::THEME_KEY]);
        self::assertNotSame($sealed[SkinPublisher::HASH_KEY], $current[SkinPublisher::HASH_KEY]);
        self::assertSame($layer, SkinPublisher::strip($current));
    }

    private function publisher(string $theme, array $roots): SkinPublisher
    {
        $tmp = sys_get_temp_dir() . '/flute-skin-publisher-none';
        $fonts = new FontRegistry($tmp, $tmp, $tmp, []);

        return new SkinPublisher(
            new SkinCompiler($tmp, $fonts),
            new SkinEditor(
                new SiteLayers(SiteDatabase::make()),
                new PresetRegistry($roots, $tmp),
                new SkinResolver(),
                $fonts,
                new DecorRegistry(),
                new DecorInstaller(),
                false,
            ),
            $theme,
        );
    }
}
