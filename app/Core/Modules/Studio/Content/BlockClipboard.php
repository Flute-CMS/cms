<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * Clipboard is client data: every node is checked against the block catalog, and one bad node refuses the whole paste.
 * Only the keys a node owns travel; ids are always fresh.
 */
final class BlockClipboard
{
    public const MAX_NODES = 24;

    private const KEYS = [
        'type',
        'schemaVersion',
        'variant',
        'settings',
        'hidden',
        'visibility',
        'motion',
        'preset',
        'overrides',
        'classes',
        'css',
    ];

    public function __construct(
        private readonly SectionRegistry $registry,
    ) {
    }

    /**
     * @param string $parentType type of the container the nodes land in; '' = document root
     * @return list<array> nodes with fresh ids, ready for DraftOps::insert
     * @throws SectionDocumentException
     */
    public function accept(mixed $raw, string $parentType, bool $css): array
    {
        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            throw SectionDocumentException::of(['clipboard' => 'paste_invalid']);
        }

        $count = 0;
        $out = [];

        foreach ($raw as $node) { // @mago-expect analysis:mixed-assignment — client clipboard
            $out[] = $this->node($node, $parentType, 1, $css, $count);
        }

        return $out;
    }

    /**
     * Insert after `$after` (its own parent), or into `$parent` at `$index` (end when null).
     *
     * @param list<array> $nodes accepted nodes
     */
    public function paste(array $doc, array $nodes, string $after, string $parent, ?int $index): array
    {
        if ($after !== '') {
            [$parent, $at] = BulkOps::place($doc, $after);
            $index = $at + 1;
        }

        $index ??= count(BulkOps::siblings($doc, $parent));

        foreach (array_values($nodes) as $offset => $node) {
            $doc = DraftOps::insert($doc, $node, $parent, $index + $offset);
        }

        return $doc;
    }

    /**
     * Put accepted `$nodes` where `$id` is, removing it and the other `$targets` (same parent only).
     *
     * @param list<array> $nodes accepted nodes
     * @param array<array-key, mixed> $targets
     * @throws SectionDocumentException
     */
    public function swap(array $doc, string $id, array $nodes, array $targets): array
    {
        $parent = BulkOps::place($doc, $id)[0];

        $ids = [];
        // @mago-expect analysis:mixed-assignment — client ids, narrowed here
        foreach ($targets as $target) {
            if (is_string($target) && $target !== $id && !in_array($target, $ids, true)) {
                $ids[] = $target;
            }
        }

        foreach ($ids as $target) {
            if (BulkOps::place($doc, $target)[0] !== $parent) {
                throw SectionDocumentException::of(['section' => 'not_found']);
            }

            $doc = DraftOps::removeSection($doc, $target);
        }

        $index = BulkOps::place($doc, $id)[1];

        return $this->paste(DraftOps::removeSection($doc, $id), $nodes, '', $parent, $index);
    }

    /** Type of the container a paste lands in ('' = root). */
    public static function parentType(array $doc, string $after, string $parent): string
    {
        if ($after !== '') {
            $parent = BulkOps::place($doc, $after)[0];
        }

        $type = $parent === '' ? '' : DraftOps::entry($doc, $parent)['type'] ?? ''; // @mago-expect analysis:mixed-assignment

        return is_string($type) ? $type : '';
    }

    private function node(mixed $raw, string $parentType, int $depth, bool $css, int &$count): array
    {
        if (!is_array($raw) || ++$count > self::MAX_NODES) {
            throw SectionDocumentException::of([
                'clipboard' => $count > self::MAX_NODES ? 'too_many' : 'paste_invalid',
            ]);
        }

        $type = is_string($raw['type'] ?? null) ? $raw['type'] : '';
        $class = $this->registry->get($type);

        if ($class === null || $class::meta()->system) {
            throw SectionDocumentException::of(['clipboard' => 'paste_unknown']);
        }

        $parent = $parentType === '' ? null : $this->registry->get($parentType);
        $fits = $parent === null ? $parentType === '' && $class::standalone() : $parent::acceptsChild($type);

        if (!$fits || $depth > DocumentNormalizer::MAX_DEPTH) {
            throw SectionDocumentException::of(['clipboard' => 'paste_not_allowed']);
        }

        $node = array_intersect_key($raw, array_flip(self::KEYS));
        if (!$css) {
            unset($node['css'], $node['classes']);
        }

        $node['id'] = 's_' . bin2hex(random_bytes(4));
        $node['type'] = $type;
        $children = is_array($raw[TreePath::CHILDREN] ?? null) ? $raw[TreePath::CHILDREN] : [];

        if ($children !== []) {
            $node[TreePath::CHILDREN] = array_map(fn(mixed $child): array => $this->node(
                $child,
                $type,
                $depth + 1,
                $css,
                $count,
            ), array_values($children));
        }

        return $node;
    }
}
