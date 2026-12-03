<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Http\StudioInjector;
use PHPUnit\Framework\TestCase;

final class RedirectPreviewTest extends TestCase
{
    public function testKeepsStudioParamsAndDropsTheRest(): void
    {
        $url = StudioInjector::keepPreview('/profile/7', [
            'studio' => 'canvas',
            'studio_theme' => 'scrap',
            'studio_frame' => 'header.layout:side',
            'tab' => 'stats',
            'studiox' => '1',
        ]);

        self::assertSame('/profile/7?studio=canvas&studio_theme=scrap&studio_frame=header.layout%3Aside', $url);
    }

    public function testAppendsToAnExistingQuery(): void
    {
        self::assertSame('/p?a=1&studio_theme=x', StudioInjector::keepPreview('/p?a=1', ['studio_theme' => 'x']));
    }

    public function testDoesNotRepeatParamsTheTargetAlreadyHas(): void
    {
        self::assertSame('/p?studio=canvas&studio_theme=x', StudioInjector::keepPreview('/p?studio=canvas', [
            'studio' => 'canvas',
            'studio_theme' => 'x',
        ]));
    }

    public function testKeepsTheFragmentLast(): void
    {
        self::assertSame('/t/1?studio=canvas#p5', StudioInjector::keepPreview('/t/1#p5', ['studio' => 'canvas']));
    }

    public function testLeavesUrlAloneWithoutPreview(): void
    {
        self::assertSame('/profile/7', StudioInjector::keepPreview('/profile/7', [
            'tab' => 'stats',
            'studio_theme' => ['x'],
        ]));
    }
}
