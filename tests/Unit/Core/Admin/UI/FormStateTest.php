<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Form\DirtyDiff;
use Flute\Admin\UI\Form\FormSnapshot;
use Flute\Tests\Support\FluteTestCase;

final class FormStateTest extends FluteTestCase
{
    public function test_snapshot_hash_is_key_order_independent(): void
    {
        $a = FormSnapshot::from(['name' => 'Bob', 'email' => 'b@x.io']);
        $b = FormSnapshot::from(['email' => 'b@x.io', 'name' => 'Bob']);

        self::assertTrue($a->equals($b));
        self::assertSame($a->hash(), $b->hash());
    }

    public function test_snapshot_ignores_surrounding_whitespace(): void
    {
        $snapshot = FormSnapshot::from(['name' => 'Bob']);
        self::assertTrue($snapshot->matches(['name' => '  Bob  ']));
    }

    public function test_snapshot_detects_real_change(): void
    {
        $snapshot = FormSnapshot::from(['name' => 'Bob']);
        self::assertFalse($snapshot->matches(['name' => 'Alice']));
    }

    public function test_dirty_diff_reports_changed_added_and_removed(): void
    {
        $initial = ['name' => 'Bob', 'email' => 'b@x.io', 'old' => '1'];
        $current = ['name' => 'Alice', 'email' => 'b@x.io', 'new' => '2'];

        self::assertSame(['name', 'new', 'old'], DirtyDiff::between($initial, $current));
        self::assertTrue(DirtyDiff::isDirty($initial, $current));
    }

    public function test_dirty_diff_clean_when_only_whitespace_differs(): void
    {
        $initial = ['name' => 'Bob'];
        $current = ['name' => ' Bob '];

        self::assertSame([], DirtyDiff::between($initial, $current));
        self::assertFalse(DirtyDiff::isDirty($initial, $current));
    }

    public function test_only_dirty_reduces_payload(): void
    {
        $current = ['name' => 'Alice', 'email' => 'a@x.io', 'role' => 'admin'];
        $reduced = DirtyDiff::onlyDirty($current, ['name', 'role']);

        self::assertSame(['name' => 'Alice', 'role' => 'admin'], $reduced);
    }

    public function test_nested_arrays_are_compared(): void
    {
        $initial = ['meta' => ['a' => '1', 'b' => '2']];
        $current = ['meta' => ['a' => '1', 'b' => '3']];

        self::assertSame(['meta'], DirtyDiff::between($initial, $current));
    }
}
