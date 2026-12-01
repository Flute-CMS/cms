<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Skin\SkinAxes;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Tests\Support\FluteTestCase;

final class SkinAxesTest extends FluteTestCase
{
    public function test_a_picked_picture_survives_a_preset_that_never_declared_one(): void
    {
        $preset = json_decode(
            (string) file_get_contents(self::projectPath('app/Themes/standard/presets/skin/warm.json')),
            true,
        );
        $image = ['url' => '/assets/uploads/hero.webp', 'fit' => 'tile', 'opacity' => 40];

        self::assertArrayNotHasKey(SkinAxes::IMAGE, $preset['values']);

        $resolved = ( new SkinResolver() )->resolve(
            SkinEditor::CORE,
            $preset['values'],
            [],
            [SkinAxes::IMAGE => $image],
        );

        self::assertSame($image, $resolved['values'][SkinAxes::IMAGE]);
        self::assertSame([], $resolved['journal']);
    }
}
