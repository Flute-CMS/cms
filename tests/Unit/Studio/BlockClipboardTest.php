<?php

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\Catalog\GridSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabsSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\BlockClipboard;
use Flute\Core\Modules\Studio\Content\BulkOps;
use Flute\Tests\Support\FluteTestCase;

final class ClipboardSystemSection extends \Flute\Core\Modules\Sections\Sections\Section
{
    public static function key(): string
    {
        return 'clip.system';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'tb.outline.x', 'test', DataPolicy::none(), true);
    }

    public static function fields(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sections::sections.hero';
    }
}

/** Paste validation against the block catalog and the bulk ops of a multi-selection. */
final class BlockClipboardTest extends FluteTestCase
{
    private function clipboard(): BlockClipboard
    {
        $registry = new SectionRegistry();
        foreach ([
            HeroSection::class,
            GridSection::class,
            TabsSection::class,
            TabSection::class,
            ClipboardSystemSection::class,
        ] as $class) {
            $registry->register($class);
        }

        return new BlockClipboard($registry);
    }

    private static function doc(): array
    {
        return [
            'version' => 3,
            'meta' => ['title' => 'T'],
            'sections' => [
                ['id' => 'a', 'type' => 'hero', 'settings' => []],
                [
                    'id' => 'g',
                    'type' => 'layout.grid',
                    'settings' => [],
                    'children' => [
                        ['id' => 'g1', 'type' => 'hero', 'settings' => []],
                        ['id' => 'g2', 'type' => 'hero', 'settings' => []],
                    ],
                ],
                ['id' => 'b', 'type' => 'hero', 'settings' => [], 'hidden' => true],
                ['id' => 'sys', 'type' => 'clip.system', 'settings' => [], 'system' => true],
            ],
        ];
    }

    private static function ids(array $list): array
    {
        return array_map(static fn(array $node): string => $node['id'], $list);
    }

    public function test_known_blocks_get_fresh_ids_and_only_their_own_keys(): void
    {
        $nodes = $this->clipboard()->accept(
            [
                [
                    'id' => 'a',
                    'type' => 'hero',
                    'settings' => ['title' => 'x'],
                    'motion' => ['enter' => 'fade'],
                    'evil' => 1,
                    'css' => 'a{}',
                ],
            ],
            '',
            false,
        );

        self::assertCount(1, $nodes);
        self::assertNotSame('a', $nodes[0]['id']);
        self::assertMatchesRegularExpression('/^s_[0-9a-f]{8}$/', $nodes[0]['id']);
        self::assertSame(['title' => 'x'], $nodes[0]['settings']);
        self::assertSame(['enter' => 'fade'], $nodes[0]['motion']);
        self::assertArrayNotHasKey('evil', $nodes[0]);
        self::assertArrayNotHasKey('css', $nodes[0], 'custom CSS needs its own right');
    }

    public function test_css_travels_with_the_css_right(): void
    {
        $nodes = $this->clipboard()->accept([['type' => 'hero', 'css' => 'a{}']], '', true);

        self::assertSame('a{}', $nodes[0]['css']);
    }

    /** @return iterable<string, array{0: mixed, 1: string, 2: string}> */
    public static function refused(): iterable
    {
        yield 'not a list' => [['type' => 'hero'], '', 'paste_invalid'];
        yield 'empty' => [[], '', 'paste_invalid'];
        yield 'garbage' => ['{"flute":1}', '', 'paste_invalid'];
        yield 'unknown type' => [[['type' => 'shop.cart']], '', 'paste_unknown'];
        yield 'system block' => [[['type' => 'clip.system']], '', 'paste_unknown'];
        yield 'tab at the root' => [[['type' => 'layout.tab']], '', 'paste_not_allowed'];
        yield 'hero inside tabs' => [[['type' => 'hero']], 'layout.tabs', 'paste_not_allowed'];
        yield 'bad child' => [[['type' => 'layout.tabs', 'children' => [['type' => 'hero']]]], '', 'paste_not_allowed'];
        yield 'too many' => [array_fill(0, BlockClipboard::MAX_NODES + 1, ['type' => 'hero']), '', 'too_many'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function test_refuses_what_the_catalog_does_not_allow(mixed $raw, string $parent, string $code): void
    {
        try {
            $this->clipboard()->accept($raw, $parent, true);
            self::fail('paste accepted');
        } catch (SectionDocumentException $e) {
            self::assertSame($code, array_values($e->errors)[0]);
        }
    }

    public function test_nested_children_are_checked_and_reid(): void
    {
        $nodes = $this->clipboard()->accept(
            [
                [
                    'type' => 'layout.tabs',
                    'children' => [['id' => 'x', 'type' => 'layout.tab', 'children' => [['type' => 'hero']]]],
                ],
            ],
            '',
            false,
        );

        self::assertNotSame('x', $nodes[0]['children'][0]['id']);
        self::assertSame('hero', $nodes[0]['children'][0]['children'][0]['type']);
    }

    public function test_paste_lands_after_the_selected_block_in_its_parent(): void
    {
        $clipboard = $this->clipboard();
        $doc = self::doc();
        $nodes = $clipboard->accept(
            [['id' => 'n1', 'type' => 'hero'], ['id' => 'n2', 'type' => 'hero']],
            'layout.grid',
            false,
        );
        $after = $clipboard->paste($doc, $nodes, 'g1', '', null);

        self::assertSame('layout.grid', BlockClipboard::parentType($doc, 'g1', ''));
        self::assertSame(['g1', $nodes[0]['id'], $nodes[1]['id'], 'g2'], self::ids($after['sections'][1]['children']));
        self::assertSame(
            ['a', 'g', 'b', 'sys', $nodes[0]['id']],
            self::ids($clipboard->paste($doc, [$nodes[0]], '', '', null)['sections']),
        );
    }

    public function test_bulk_remove_skips_system_and_nested_nodes(): void
    {
        $after = BulkOps::apply(self::doc(), 'remove', ['a', 'g', 'g1', 'sys', 'nope']);

        self::assertSame(['b', 'sys'], self::ids($after['sections']));
    }

    public function test_bulk_duplicate_and_hide_are_one_write(): void
    {
        $doc = BulkOps::apply(self::doc(), 'duplicate', ['a', 'b']);
        self::assertCount(6, $doc['sections']);

        $hidden = BulkOps::apply(self::doc(), 'hide', ['a', 'b']);
        self::assertTrue($hidden['sections'][0]['hidden']);
        self::assertTrue($hidden['sections'][2]['hidden'], 'a mixed selection hides everything');

        $shown = BulkOps::apply($hidden, 'hide', ['a', 'b']);
        self::assertFalse($shown['sections'][0]['hidden']);
        self::assertFalse($shown['sections'][2]['hidden']);
    }

    public function test_bulk_move_keeps_the_group_together(): void
    {
        self::assertSame(
            ['b', 'a', 'g', 'sys'],
            self::ids(BulkOps::apply(self::doc(), 'down', ['a', 'g'])['sections']),
        );
        self::assertSame(['a', 'g', 'b', 'sys'], self::ids(BulkOps::apply(self::doc(), 'up', ['a', 'g'])['sections']));
    }

    public function test_swap_puts_the_kept_variant_where_its_blocks_were(): void
    {
        $clipboard = $this->clipboard();
        $nodes = $clipboard->accept(
            [['type' => 'hero', 'settings' => ['title' => 'v']], ['type' => 'hero']],
            '',
            false,
        );

        $one = $clipboard->swap(self::doc(), 'a', $nodes, []);
        self::assertSame([$nodes[0]['id'], $nodes[1]['id'], 'g', 'b', 'sys'], self::ids($one['sections']));
        self::assertSame('v', $one['sections'][0]['settings']['title']);

        // A run of blocks: all of them go, the variant takes the place of the first, whatever the order given.
        $run = $clipboard->swap(self::doc(), 'g', [$nodes[0]], ['b', 'g']);
        self::assertSame(['a', $nodes[0]['id'], 'sys'], self::ids($run['sections']));

        $inside = $clipboard->swap(self::doc(), 'g1', [$nodes[0]], []);
        self::assertSame([$nodes[0]['id'], 'g2'], self::ids($inside['sections'][1]['children']));
    }

    public function test_swap_refuses_blocks_of_another_parent_or_unknown_ids(): void
    {
        $clipboard = $this->clipboard();
        $nodes = $clipboard->accept([['type' => 'hero']], '', false);

        foreach ([['a', ['g1']], ['nope', []]] as [$id, $targets]) {
            try {
                $clipboard->swap(self::doc(), $id, $nodes, $targets);
                self::fail("swap of {$id} accepted");
            } catch (SectionDocumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_bulk_refuses_unknown_action_and_empty_selection(): void
    {
        foreach ([['publish', ['a']], ['remove', ['sys']], ['remove', []]] as [$action, $ids]) {
            try {
                BulkOps::apply(self::doc(), $action, $ids);
                self::fail("{$action} accepted");
            } catch (SectionDocumentException) {
                self::assertTrue(true);
            }
        }
    }
}
