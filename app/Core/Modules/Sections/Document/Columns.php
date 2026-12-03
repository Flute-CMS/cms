<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\Catalog\StackSection;

/**
 * Columns made by placing one block beside another: a `layout.row` whose children are `layout.stack`
 * columns. The row and its columns come and go with the blocks — nobody builds or deletes them by hand.
 */
final class Columns
{
    public const SIDES = ['left', 'right'];

    /**
     * Put $sectionId to the left or right of $targetId. A target that already sits in a row gets a new
     * column next to its own; any other target is replaced, in its slot, by a row of two columns.
     *
     * @throws SectionDocumentException
     */
    public static function beside(array $doc, string $sectionId, string $targetId, string $side): array
    {
        if (!in_array($side, self::SIDES, true)) {
            throw SectionDocumentException::of(['side' => 'unknown']);
        }

        if ($sectionId === $targetId || TreePath::contains($doc, $sectionId, $targetId)) {
            throw SectionDocumentException::of(['section' => 'cycle']);
        }

        $node = DraftOps::entry($doc, $sectionId);
        $doc = DraftOps::without($doc, $sectionId);
        $after = $side === 'right' ? 1 : 0;
        [$row, $index] = self::rowOf($doc, $targetId, $after);

        if ($row === '') {
            $path = TreePath::require($doc, $targetId);
            $parent = count($path) > 1 ? (string) ( TreePath::at($doc, array_slice($path, 0, -1))['id'] ?? '' ) : '';
            $slot = $path[count($path) - 1];
            $target = DraftOps::entry($doc, $targetId);

            $doc = DraftOps::without($doc, $targetId);
            [$doc, $row] = self::fresh($doc, RowSection::class, $parent, $slot);
            $doc = self::columnOf($doc, $row, 0, $target);
            $index = $after;
        }

        if (count(TreePath::childrenOf(DraftOps::entry($doc, $row))) >= RowSection::maxChildren()) {
            throw SectionDocumentException::tooMany('children', (int) RowSection::maxChildren());
        }

        return self::columnOf($doc, $row, $index, $node);
    }

    /** A new row comes with two empty columns: an empty row has no place to put a block in. */
    public static function add(array $doc, string $parent, ?int $index): array
    {
        [$doc, $row] = self::fresh(
            $doc,
            RowSection::class,
            $parent,
            $index ?? count(TreePath::containerAt($doc, $parent)),
        );
        [$doc] = self::fresh($doc, StackSection::class, $row, 0);
        [$doc] = self::fresh($doc, StackSection::class, $row, 1);

        return $doc;
    }

    /**
     * Drops what a move or removal left behind: a column that lost its last block, and a row that is
     * down to one column (its blocks take the row's place). Only containers the change emptied are
     * touched — a row someone keeps with a single column stays. `$keep` names a row to leave as it is:
     * a block rearranged inside its own row must not take a column away.
     */
    public static function tidy(array $before, array $after, string $keep = ''): array
    {
        $had = [];
        TreePath::walk($before, static function (array $node) use (&$had): void {
            $had[(string) ( $node['id'] ?? '' )] = count(TreePath::childrenOf($node));
        });

        if (is_array($after['sections'] ?? null)) {
            $after['sections'] = self::tidied(array_values($after['sections']), $had, false, $keep);
        }

        return $after;
    }

    /**
     * @param list<mixed> $nodes
     * @param array<string, int> $had children per node id before the change
     * @return list<mixed>
     */
    private static function tidied(array $nodes, array $had, bool $inRow, string $keep): array
    {
        $out = [];

        foreach ($nodes as $node) {
            if (!is_array($node)) {
                $out[] = $node;

                continue;
            }

            $type = (string) ( $node['type'] ?? '' );
            $kept = $keep !== '' && ( $node['id'] ?? '' ) === $keep;
            $kids = self::tidied(TreePath::childrenOf($node), $had, !$kept && $type === RowSection::key(), $keep);
            $shrunk = !$kept && count($kids) < ( $had[(string) ( $node['id'] ?? '' )] ?? 0 );

            if ($shrunk && $kids === [] && ( $type === RowSection::key() || $inRow && $type === StackSection::key() )) {
                continue;
            }

            if ($shrunk && $type === RowSection::key() && count($kids) === 1 && is_array($kids[0])) {
                $lone = $kids[0];
                $out = [
                    ...$out,
                    ...( ( $lone['type'] ?? '' ) === StackSection::key() ? TreePath::childrenOf($lone) : [$lone] ),
                ];

                continue;
            }

            if ($kids !== [] || isset($node[TreePath::CHILDREN])) {
                $node[TreePath::CHILDREN] = $kids;
            }

            $out[] = $node;
        }

        return $out;
    }

    /**
     * A column carried out of its row is not a block of its own: its blocks take its place. Without this a
     * column dropped into another column stayed there as a stack inside a stack.
     */
    public static function unwrapped(array $before, array $after, string $id): array
    {
        $path = TreePath::locate($after, $id);
        $node = $path === null ? null : TreePath::at($after, $path);

        if (
            $path === null
            || ( $node['type'] ?? '' ) !== StackSection::key()
            || !self::column($before, $id)
            || self::column($after, $id)
        ) {
            return $after;
        }

        $list = &TreePath::listAt($after, $path);
        array_splice($list, $path[count($path) - 1], 1, TreePath::childrenOf($node));
        unset($list);

        return $after;
    }

    private static function column(array $doc, string $id): bool
    {
        $path = TreePath::locate($doc, $id) ?? [];
        $parent = count($path) > 1 ? TreePath::at($doc, array_slice($path, 0, -1)) ?? [] : [];

        return ( $parent['type'] ?? '' ) === RowSection::key();
    }

    /** The nearest row a block sits in, '' when it sits in none. */
    public static function rowAround(array $doc, string $id): string
    {
        $path = TreePath::locate($doc, $id) ?? [];

        for ($depth = count($path) - 1; $depth > 0; $depth--) {
            $node = TreePath::at($doc, array_slice($path, 0, $depth)) ?? [];

            if (( $node['type'] ?? '' ) === RowSection::key()) {
                return (string) ( $node['id'] ?? '' );
            }
        }

        return '';
    }

    /** @return array{0: string, 1: int} the row the target belongs to and the column slot beside it; '' = no row */
    private static function rowOf(array $doc, string $targetId, int $after): array
    {
        $path = TreePath::require($doc, $targetId);
        $node = TreePath::at($doc, $path) ?? [];

        if (( $node['type'] ?? '' ) === RowSection::key()) {
            return [$targetId, $after === 1 ? count(TreePath::childrenOf($node)) : 0];
        }

        $parent = count($path) > 1 ? TreePath::at($doc, array_slice($path, 0, -1)) ?? [] : [];
        if (( $parent['type'] ?? '' ) === RowSection::key()) {
            return [(string) $parent['id'], $path[count($path) - 1] + $after];
        }

        $grand = count($path) > 2 ? TreePath::at($doc, array_slice($path, 0, -2)) ?? [] : [];
        if (( $parent['type'] ?? '' ) === StackSection::key() && ( $grand['type'] ?? '' ) === RowSection::key()) {
            return [(string) $grand['id'], $path[count($path) - 2] + $after];
        }

        return ['', 0];
    }

    private static function columnOf(array $doc, string $row, int $index, array $node): array
    {
        if (( $node['type'] ?? '' ) === StackSection::key()) {
            return DraftOps::insert($doc, $node, $row, $index);
        }

        [$doc, $stack] = self::fresh($doc, StackSection::class, $row, $index);

        return DraftOps::insert($doc, $node, $stack);
    }

    /**
     * @param class-string<RowSection|StackSection> $class
     * @return array{0: array, 1: string} the document and the new container's id
     */
    private static function fresh(array $doc, string $class, string $parent, int $index): array
    {
        // A column holds whole blocks, one under another: they need more air between them than a stack of lines.
        $settings = $class === StackSection::class
            ? ['gap' => 'lg'] + $class::defaultSettings()
            : $class::defaultSettings();
        $doc = DraftOps::addSection($doc, $class::key(), $settings, $class::schemaVersion(), $index, [], $parent);
        $list = TreePath::containerAt($doc, $parent);

        return [$doc, (string) ( $list[$index]['id'] ?? '' )];
    }
}
