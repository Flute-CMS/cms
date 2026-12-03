<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Roles\Handlers\ReorderRolesAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Drag-to-rank must stick even when roles share a priority (new roles start at
 * 0), and must never lift any role above the highest priority already in play.
 */
final class RoleReorderSlotsTest extends TestCase
{
    /** @return iterable<string, array{list<int>, list<int>}> */
    public static function cases(): iterable
    {
        yield 'distinct values are a plain permutation' => [[10, 5, 1], [10, 5, 1]];
        yield 'ties under a gap lift upward' => [[10, 0, 0, 0], [10, 2, 1, 0]];
        yield 'ties at the top push downward' => [[5, 5, 5], [5, 4, 3]];
        yield 'no room above the ties pushes down' => [[4, 3, 3, 3], [4, 3, 2, 1]];
    }

    /**
     * @param list<int> $slots
     * @param list<int> $expected
     */
    #[DataProvider('cases')]
    public function test_slots_become_strictly_descending_without_escalation(array $slots, array $expected): void
    {
        $out = ReorderRolesAction::distinct($slots);

        self::assertSame($expected, $out);
        self::assertLessThanOrEqual($slots[0], max($out));
        self::assertCount(count($out), array_unique($out));
    }
}
