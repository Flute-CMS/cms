<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\TemplateAssets;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A bundle compile on a 128 MB host is given room instead of dying mid-sheet.
 * Own process: PHP refuses to lower the limit below what a long suite run already holds.
 */
final class ScssMemoryRoomTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_low_limit_is_raised_for_the_compile_and_a_higher_one_is_kept(): void
    {
        $was = (string) ini_get('memory_limit');
        $room = new ReflectionMethod(TemplateAssets::class, 'roomToCompile');

        try {
            ini_set('memory_limit', '128M');
            $room->invoke(null);
            self::assertSame('512M', ini_get('memory_limit'));

            ini_set('memory_limit', '1G');
            $room->invoke(null);
            self::assertSame('1G', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $was);
        }
    }
}
