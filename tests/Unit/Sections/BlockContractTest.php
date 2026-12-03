<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Tests\Support\FluteTestCase;

final class BlockContractTest extends FluteTestCase
{
    public function test_missing_lists_absent_ids_and_hooks(): void
    {
        $contract = new BlockContract(ids: ['sidebar-nav'], hooks: ['data-nav-link']);

        self::assertSame([], $contract->missing('<aside id="sidebar-nav"><a data-nav-link href="/">x</a></aside>'));
        self::assertSame(['#sidebar-nav', '[data-nav-link]'], $contract->missing('<aside><a href="/">x</a></aside>'));
        self::assertSame(
            ['#sidebar-nav', '[data-nav-link]'],
            $contract->missing('<p title="data-nav-link">see id="sidebar-nav" and data-nav-link here</p>'),
        );
        self::assertSame(
            ['[data-nav-link]'],
            $contract->missing('<aside id="sidebar-nav"><a data-nav-link-x href="/">ü</a></aside>'),
        );
    }

    public function test_attributes_cover_ids_hooks_and_optional(): void
    {
        $contract = new BlockContract(ids: ['a'], hooks: ['data-x'], optional: ['data-y']);

        self::assertSame(['id', 'data-x', 'data-y'], $contract->attributes());
        self::assertSame([], BlockContract::none()->attributes());
    }

    public function test_flatten_keeps_scalars_and_rows(): void
    {
        $out = BlockModel::flatten([
            'title' => 'T',
            'on' => true,
            'off' => false,
            'n' => 6,
            'obj' => new \stdClass(),
            'items' => [['title' => 'a', 'children' => [['title' => 'b']]], 'junk'],
        ]);

        self::assertSame(
            [
                'title' => 'T',
                'on' => '1',
                'off' => '',
                'n' => 6,
                'items' => [['title' => 'a', 'children' => [['title' => 'b']]]],
            ],
            $out,
        );
    }
}
