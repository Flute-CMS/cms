<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Onboarding\HintState;
use PHPUnit\Framework\TestCase;

final class HintStateTest extends TestCase
{
    public function testKnownKeysAreStoredAndUnknownOnesDropped(): void
    {
        $map = HintState::apply(
            ['admin.tour' => 1],
            [
                'done.add' => 1,
                'shown.inline' => 40,
                'check.publish' => 1,
                'welcome' => 1,
                'done.nope' => 1,
                'anything' => 1,
                'off' => 'yes',
            ],
            false,
            500,
        );

        self::assertSame(
            [
                'admin.tour' => 1,
                'studio.done.add' => 500,
                'studio.shown.inline' => 9,
                'studio.check.publish' => 500,
                'studio.welcome' => 500,
            ],
            $map,
        );
    }

    public function testZeroRemovesAndResetForgetsOnlyHints(): void
    {
        $map = [
            'admin.tour' => 1,
            'studio.done.add' => 5,
            'studio.shown.columns' => 2,
            'studio.check.add' => 5,
            'studio.off' => 5,
        ];

        self::assertSame(['admin.tour' => 1, 'studio.check.add' => 5], HintState::apply($map, ['off' => 0], true, 9));
    }
}
