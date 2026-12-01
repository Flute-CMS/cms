<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Skin\DesignGate;
use PHPUnit\Framework\TestCase;

final class SkinPresetContrastTest extends TestCase
{
    public function testEveryShippedThemePassesTheContrastGateInBothSchemes(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/app/Themes/standard/presets/skin/*.json') ?: [];

        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $preset = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame([], DesignGate::contrast($preset['values']), basename($file));
        }
    }
}
