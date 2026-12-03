<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Structure\Support\StructureInput;
use Flute\Tests\Support\FluteTestCase;

final class StructureDepthTest extends FluteTestCase
{
    public function test_a_node_past_the_zone_limit_is_lifted_beside_its_parent_not_dropped(): void
    {
        $tree = [[
            'id' => '1',
            'children' => [['id' => '2', 'children' => [['id' => '3', 'children' => [['id' => '4']]]]]],
        ]];

        self::assertSame(
            [
                ['key' => '1', 'parent' => null],
                ['key' => '2', 'parent' => '1'],
                ['key' => '3', 'parent' => '1'],
                ['key' => '4', 'parent' => '1'],
            ],
            StructureInput::normalize($tree, 1, 2),
        );
    }
}
