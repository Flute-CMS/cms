<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

/**
 * Addressing inside a snapshot document tree. A path is the list
 * of child indexes from the root: [2, 0, 1] = sections[2].children[0].children[1].
 *
 * Every lookup goes through here so that ops never hand-roll a tree walk.
 */
final class TreePath
{
    public const CHILDREN = 'children';

    /** @return list<int>|null */
    public static function locate(array $doc, string $id): ?array
    {
        return self::search(self::rootOf($doc), $id, []);
    }

    /**
     * @return list<int>
     * @throws SectionDocumentException
     */
    public static function require(array $doc, string $id): array
    {
        $path = self::locate($doc, $id);

        if ($path === null) {
            throw SectionDocumentException::of(['section' => 'not_found']);
        }

        return $path;
    }

    public static function node(array $doc, string $id): ?array
    {
        $path = self::locate($doc, $id);

        return $path === null ? null : self::at($doc, $path);
    }

    /** @param list<int> $path */
    public static function at(array $doc, array $path): ?array
    {
        $node = null;
        $list = self::rootOf($doc);

        foreach ($path as $index) {
            $node = is_array($list[$index] ?? null) ? $list[$index] : null;

            if ($node === null) {
                return null;
            }

            $list = self::childrenOf($node);
        }

        return $node;
    }

    /**
     * Reference to the list that directly holds the node at $path. Missing
     * `children` on the way are created, so callers can insert without checks.
     *
     * @param list<int> $path
     * @return array reference to the owning list
     */
    public static function &listAt(array &$doc, array $path): array
    {
        if (!is_array($doc['sections'] ?? null)) {
            $doc['sections'] = [];
        }

        $list = &$doc['sections'];
        $last = count($path) - 1;

        for ($i = 0; $i < $last; $i++) {
            if (!is_array($list[$path[$i]][self::CHILDREN] ?? null)) {
                $list[$path[$i]][self::CHILDREN] = [];
            }

            $list = &$list[$path[$i]][self::CHILDREN];
        }

        return $list;
    }

    /**
     * Reference to the children list of $parentId; empty id = document root.
     *
     * @return array reference
     * @throws SectionDocumentException
     */
    public static function &containerAt(array &$doc, string $parentId): array
    {
        if ($parentId === '') {
            if (!is_array($doc['sections'] ?? null)) {
                $doc['sections'] = [];
            }

            $root = &$doc['sections'];

            return $root;
        }

        $path = self::require($doc, $parentId);
        $list = &self::listAt($doc, $path);
        $index = $path[count($path) - 1];

        if (!is_array($list[$index][self::CHILDREN] ?? null)) {
            $list[$index][self::CHILDREN] = [];
        }

        $children = &$list[$index][self::CHILDREN];

        return $children;
    }

    /** Walk the whole tree; $fn(array $node, list<int> $path, int $depth). */
    public static function walk(array $doc, callable $fn): void
    {
        self::descend(self::rootOf($doc), [], 1, $fn);
    }

    /** Total nodes in the document, nested included. */
    public static function count(array $doc): int
    {
        $total = 0;
        self::walk($doc, static function () use (&$total): void {
            $total++;
        });

        return $total;
    }

    /** True when $ancestorId is $id itself or one of its ancestors. */
    public static function contains(array $doc, string $ancestorId, string $id): bool
    {
        if ($ancestorId === $id) {
            return true;
        }

        $node = self::node($doc, $ancestorId);
        if ($node === null) {
            return false;
        }

        $found = false;
        self::descend(self::childrenOf($node), [], 1, static function (array $child) use ($id, &$found): void {
            if (( $child['id'] ?? null ) === $id) {
                $found = true;
            }
        });

        return $found;
    }

    /** @return list<array<array-key, mixed>> */
    public static function childrenOf(array $node): array
    {
        $children = $node[self::CHILDREN] ?? null;

        return is_array($children) ? array_values($children) : [];
    }

    private static function rootOf(array $doc): array
    {
        return is_array($doc['sections'] ?? null) ? array_values($doc['sections']) : [];
    }

    /**
     * @param list<int> $prefix
     * @return list<int>|null
     */
    private static function search(array $nodes, string $id, array $prefix): ?array
    {
        foreach ($nodes as $index => $node) {
            if (!is_array($node)) {
                continue;
            }

            $path = [...$prefix, (int) $index];

            if (( $node['id'] ?? null ) === $id) {
                return $path;
            }

            $found = self::search(self::childrenOf($node), $id, $path);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @param list<int> $prefix */
    private static function descend(array $nodes, array $prefix, int $depth, callable $fn): void
    {
        foreach ($nodes as $index => $node) {
            if (!is_array($node)) {
                continue;
            }

            $path = [...$prefix, (int) $index];
            $fn($node, $path, $depth);
            self::descend(self::childrenOf($node), $path, $depth + 1, $fn);
        }
    }
}
