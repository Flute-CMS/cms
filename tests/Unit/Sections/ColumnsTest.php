<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\Columns;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Tests\Support\FluteTestCase;

final class ColumnsTest extends FluteTestCase
{
    private function doc(string ...$ids): array
    {
        return [
            'version' => 1,
            'sections' => array_map(static fn(string $id): array => [
                'id' => $id,
                'type' => 'rich-text',
                'schemaVersion' => 1,
                'variant' => 'default',
                'settings' => [],
                'hidden' => false,
            ], $ids),
        ];
    }

    /** `row[stack[a], stack[b]]` → "row(stack(a) stack(b))" */
    private function shape(array $nodes): string
    {
        return implode(' ', array_map(fn(array $node): string => match ($node['type']) {
            'layout.row' => 'row(' . $this->shape($node['children'] ?? []) . ')',
            'layout.stack' => 'stack(' . $this->shape($node['children'] ?? []) . ')',
            default => $node['id'],
        }, $nodes));
    }

    public function test_a_block_beside_a_plain_block_makes_a_row_of_two_columns_in_its_slot(): void
    {
        $doc = Columns::beside($this->doc('a', 'b', 'c'), 'c', 'a', 'right');
        self::assertSame('row(stack(a) stack(c)) b', $this->shape($doc['sections']));

        $doc = Columns::beside($this->doc('a', 'b', 'c'), 'a', 'c', 'left');
        self::assertSame('b row(stack(a) stack(c))', $this->shape($doc['sections']));
    }

    public function test_a_block_beside_a_column_adds_a_column_instead_of_nesting_rows(): void
    {
        $doc = Columns::beside($this->doc('a', 'b', 'c', 'd'), 'b', 'a', 'right');
        $doc = Columns::beside($doc, 'c', 'a', 'left');
        self::assertSame('row(stack(c) stack(a) stack(b)) d', $this->shape($doc['sections']));

        $row = $doc['sections'][0]['id'];
        $doc = Columns::beside($doc, 'd', $row, 'right');
        self::assertSame('row(stack(c) stack(a) stack(b) stack(d))', $this->shape($doc['sections']));
    }

    public function test_a_row_takes_four_columns_and_a_block_cannot_sit_beside_itself(): void
    {
        $doc = $this->doc('a', 'b', 'c', 'd', 'e');
        foreach (['b', 'c', 'd'] as $id) {
            $doc = Columns::beside($doc, $id, 'a', 'right');
        }

        try {
            Columns::beside($doc, 'e', 'a', 'right');
            self::fail('a fifth column was accepted');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['children' => 'too_many'], $exception->errors);
            self::assertSame(['children' => ['max' => 4]], $exception->limits);
        }

        $this->expectException(SectionDocumentException::class);
        Columns::beside($doc, 'a', 'a', 'left');
    }

    public function test_leaving_a_row_drops_the_empty_column_and_a_one_column_row(): void
    {
        $before = Columns::beside($this->doc('a', 'b', 'c'), 'b', 'a', 'right');
        $before = Columns::beside($before, 'c', 'b', 'right');

        $after = Columns::tidy($before, DraftOps::moveSection($before, 'c', 1));
        self::assertSame('row(stack(a) stack(b)) c', $this->shape($after['sections']));

        $last = Columns::tidy($after, DraftOps::removeSection($after, 'b'));
        self::assertSame('a c', $this->shape($last['sections']));
    }

    public function test_a_block_rearranged_inside_its_row_keeps_the_columns(): void
    {
        $before = Columns::beside($this->doc('a', 'b'), 'b', 'a', 'right');
        $left = $before['sections'][0]['children'][0]['id'];
        $row = $before['sections'][0]['id'];
        $moved = DraftOps::moveSection($before, 'b', 1, $left);

        self::assertSame($row, Columns::rowAround($moved, 'b'));
        self::assertSame('row(stack(a b) stack())', $this->shape(Columns::tidy($before, $moved, $row)['sections']));
        self::assertSame('a b', $this->shape(Columns::tidy($before, $moved)['sections']));
    }

    public function test_a_column_dropped_into_another_column_leaves_its_blocks_not_a_nested_stack(): void
    {
        $before = Columns::beside($this->doc('a', 'b'), 'b', 'a', 'right');
        [$left, $right] = array_column($before['sections'][0]['children'], 'id');
        $moved = Columns::unwrapped($before, DraftOps::moveSection($before, $right, 1, $left), $right);

        self::assertSame('row(stack(a b))', $this->shape($moved['sections']));
        self::assertSame('a b', $this->shape(Columns::tidy($before, $moved)['sections']));
    }

    public function test_a_new_row_comes_with_two_empty_columns(): void
    {
        $doc = Columns::add($this->doc('a', 'b'), '', 1);

        self::assertSame('a row(stack() stack()) b', $this->shape($doc['sections']));
        self::assertSame(
            'a b row(stack() stack())',
            $this->shape(Columns::add($this->doc('a', 'b'), '', null)['sections']),
        );
    }

    public function test_a_row_kept_with_one_column_is_left_alone(): void
    {
        $doc = $this->doc('a', 'b', 'c');
        $doc = Columns::beside($doc, 'b', 'a', 'right');
        $kept = DraftOps::removeSection($doc, 'b');
        $kept['sections'][0]['children'] = [$kept['sections'][0]['children'][0]];

        $after = Columns::tidy($kept, DraftOps::removeSection($kept, 'c'));
        self::assertSame('row(stack(a))', $this->shape($after['sections']));
    }
}
