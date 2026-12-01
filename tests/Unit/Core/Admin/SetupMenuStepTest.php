<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use PHPUnit\Framework\TestCase;

final class SetupMenuStepTest extends TestCase
{
    public function test_the_menu_counts_only_what_the_owner_did(): void
    {
        $starter = [
            ['id' => 1, 'created' => 1000, 'updated' => 1000],
            ['id' => 2, 'created' => 1001, 'updated' => null],
        ];

        self::assertFalse(SetupChecklist::menuTouched($starter, []), 'a fresh install');
        self::assertFalse(
            SetupChecklist::menuTouched([...$starter, ['id' => 3, 'created' => 5000, 'updated' => null]], [3 => true]),
            'a module adding its item later',
        );
        self::assertTrue(SetupChecklist::menuTouched([
            ...$starter,
            ['id' => 3, 'created' => 5000, 'updated' => null],
        ], []));
        self::assertTrue(
            SetupChecklist::menuTouched([['id' => 1, 'created' => 1000, 'updated' => 1200]], []),
            'an edited item',
        );
    }
}
