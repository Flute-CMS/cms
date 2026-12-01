<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Http\StudioBoot;
use Flute\Core\Modules\Studio\Presets\Preset;
use Flute\Tests\Support\FluteTestCase;

final class StudioBootTest extends FluteTestCase
{
    private const LANG = 'app/Core/Modules/Studio/Resources/lang/';

    public function test_theme_presets_carry_four_light_swatches(): void
    {
        $preset = Preset::fromArray([
            'key' => 'flute.test',
            'version' => '1.0.0',
            'values' => [
                'background' => ['light' => '#FAF8FD', 'dark' => '#0d0a14'],
                'foreground' => ['light' => '#1b1725', 'dark' => '#f3f0f9'],
                'accent' => '#8b5cf6',
            ],
        ]);

        self::assertSame(['#faf8fd', '', '#1b1725', '#8b5cf6'], StudioBoot::swatches($preset));
    }

    public function test_skeleton_available_flag(): void
    {
        self::assertSame(['available' => true], StudioBoot::skeleton(true));
        self::assertSame(['available' => false], StudioBoot::skeleton(false));
    }

    public function test_scripts_available_flag(): void
    {
        self::assertSame(['available' => true], StudioBoot::scripts(true));
        self::assertSame(['available' => false], StudioBoot::scripts(false));
    }

    public function test_text_flattens_every_editor_key_through_the_translator(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');

        $text = StudioBoot::text();

        // The stub echoes the key: the value proves the domain + dotted path reach __().
        self::assertSame('studio-editor.topbar.undo', $text['topbar.undo']);
        self::assertSame('studio-editor.palette.categories.saved', $text['palette.categories.saved']);
        self::assertSame(array_keys(self::flat('en')), array_keys($text));
    }

    public function test_ru_and_en_carry_the_same_non_empty_keys(): void
    {
        $en = self::flat('en');
        $ru = self::flat('ru');

        self::assertSame(array_keys($en), array_keys($ru));

        foreach ([...$en, ...array_values($ru)] as $key => $value) {
            self::assertNotSame('', trim($value), (string) $key);
        }
    }

    /** @return array<string, string> */
    private static function flat(string $locale): array
    {
        $out = [];
        $walk = static function (array $node, string $prefix) use (&$walk, &$out): void {
            foreach ($node as $key => $value) {
                is_array($value) ? $walk($value, $prefix . $key . '.') : ( $out[$prefix . $key] = (string) $value );
            }
        };
        $walk(require self::projectPath(self::LANG . $locale . '/studio-editor.php'), '');

        return $out;
    }
}
