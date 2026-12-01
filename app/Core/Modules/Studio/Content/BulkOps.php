<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;

/**
 * One draft write per op, so one undo step. System nodes are skipped; a node inside another selected node is left to its ancestor.
 */
final class BulkOps
{
    public const ACTIONS = ['remove', 'duplicate', 'hide', 'up', 'down'];

    public const MAX_IDS = 50;

    /** @param list<mixed> $ids */
    public static function apply(array $doc, string $action, array $ids): array
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw SectionDocumentException::of(['bulk' => 'unknown']);
        }

        $roots = self::roots($doc, $ids);

        if ($roots === []) {
            throw SectionDocumentException::of(['bulk' => 'bulk_empty']);
        }

        if ($action === 'hide') {
            return self::hide($doc, $roots);
        }

        if ($action === 'up' || $action === 'down') {
            return self::shift($doc, $roots, $action === 'up' ? -1 : 1);
        }

        foreach ($roots as $id) {
            $doc = $action === 'remove' ? DraftOps::removeSection($doc, $id) : DraftOps::duplicateSection($doc, $id);
        }

        return $doc;
    }

    /**
     * Where a node sits: its parent id ('' = root) and its index among the siblings.
     *
     * @return array{0: string, 1: int}
     */
    public static function place(array $doc, string $id): array
    {
        /** @var list<int> $path */
        $path = TreePath::require($doc, $id);
        $index = (int) end($path);
        $parent = count($path) > 1 ? TreePath::at($doc, array_slice($path, 0, -1)) : null;

        return [is_array($parent) ? (string) ( $parent['id'] ?? '' ) : '', $index];
    }

    /** Children of `$parent` ('' = the document root). */
    public static function siblings(array $doc, string $parent): array
    {
        if ($parent !== '') {
            return TreePath::childrenOf(DraftOps::entry($doc, $parent));
        }

        return is_array($doc['sections'] ?? null) ? $doc['sections'] : [];
    }

    /**
     * @param list<mixed> $ids
     * @return list<string>
     */
    private static function roots(array $doc, array $ids): array
    {
        $wanted = [];
        foreach (array_slice($ids, 0, self::MAX_IDS) as $id) { // @mago-expect analysis:mixed-assignment — client ids
            if (is_string($id)) {
                $wanted[$id] = true;
            }
        }

        /** @var list<string> $found */
        $found = [];
        TreePath::walk($doc, static function (array $node) use ($wanted, &$found): void {
            $id = is_string($node['id'] ?? null) ? $node['id'] : '';
            if (isset($wanted[$id]) && !DraftOps::locked($node)) { // @mago-expect analysis:mixed-argument — TreePath::walk node
                $found[] = $id;
            }
        });

        $out = [];
        foreach ($found as $id) {
            $nested = false;
            foreach ($found as $other) {
                $nested = $nested || $other !== $id && TreePath::contains($doc, $other, $id);
            }

            if (!$nested) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $ids
     */
    private static function hide(array $doc, array $ids): array
    {
        $hide = false;
        foreach ($ids as $id) {
            $hide = $hide || empty(DraftOps::entry($doc, $id)['hidden']);
        }

        foreach ($ids as $id) {
            if (empty(DraftOps::entry($doc, $id)['hidden']) === $hide) {
                $doc = DraftOps::toggleSection($doc, $id);
            }
        }

        return $doc;
    }

    /**
     * One step up/down among siblings; a node at the edge (or behind a selected one stuck there) stays.
     *
     * @param list<string> $ids
     */
    private static function shift(array $doc, array $ids, int $step): array
    {
        foreach ($step < 0 ? $ids : array_reverse($ids) as $id) {
            [$parent, $index] = self::place($doc, $id);
            $target = $index + $step;
            $next = self::siblings($doc, $parent)[$target] ?? null; // @mago-expect analysis:mixed-assignment — stored document
            $neighbour = is_array($next) && is_string($next['id'] ?? null) ? $next['id'] : '';

            if ($neighbour === '' || in_array($neighbour, $ids, true)) {
                continue;
            }

            $doc = DraftOps::moveSection($doc, $id, $target, $parent);
        }

        return $doc;
    }
}
