<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Modules\Sections\Support\MotionSpec;
use Flute\Core\Modules\Sections\Support\VisibilityGate;

/**
 * Pure ops on a snapshot document tree. Do not validate settings —
 * that is DocumentNormalizer on write (SectionPageService::saveDraft), which also
 * owns the accepts()/depth contract. Here: structural caps only.
 * Each op returns a NEW document array.
 */
final class DraftOps
{
    public static function addSection(
        array $doc,
        string $type,
        array $settings,
        int $schemaVersion,
        ?int $index = null,
        array $preset = [],
        string $parentId = '',
    ): array {
        return self::insert($doc, self::fresh($type, $settings, $schemaVersion, $preset), $parentId, $index);
    }

    /** @param string $parentId empty = document root */
    public static function insert(array $doc, array $node, string $parentId = '', ?int $index = null): array
    {
        self::assertRoom($doc, $parentId);

        $list = &TreePath::containerAt($doc, $parentId);
        $index = $index === null ? count($list) : max(0, min($index, count($list)));
        array_splice($list, $index, 0, [$node]);
        unset($list);

        return $doc;
    }

    public static function removeSection(array $doc, string $sectionId): array
    {
        self::assertUnlocked($doc, $sectionId);

        return self::detach($doc, $sectionId)[0];
    }

    /**
     * Move a node under $parentId at $toIndex. Moving a node into its own subtree
     * would detach the branch from the document — rejected, not silently fixed.
     */
    public static function moveSection(array $doc, string $sectionId, int $toIndex, string $parentId = ''): array
    {
        if ($parentId !== '' && TreePath::contains($doc, $sectionId, $parentId)) {
            throw SectionDocumentException::of(['section' => 'cycle']);
        }

        [$doc, $node] = self::detach($doc, $sectionId);

        $list = &TreePath::containerAt($doc, $parentId);
        $toIndex = max(0, min($toIndex, count($list)));
        array_splice($list, $toIndex, 0, [$node]);
        unset($list);

        return $doc;
    }

    public static function duplicateSection(array $doc, string $sectionId): array
    {
        self::assertUnlocked($doc, $sectionId);

        $path = TreePath::require($doc, $sectionId);
        $copy = self::reid(TreePath::at($doc, $path) ?? []);

        $doc = self::assertRoomAt($doc, $path, count(self::flatten($copy)));

        $list = &TreePath::listAt($doc, $path);
        array_splice($list, $path[count($path) - 1] + 1, 0, [$copy]);
        unset($list);

        return $doc;
    }

    public static function toggleSection(array $doc, string $sectionId): array
    {
        self::assertUnlocked($doc, $sectionId);
        $node = &self::slot($doc, $sectionId);
        $node['hidden'] = !( $node['hidden'] ?? false );
        unset($node);

        return $doc;
    }

    public static function setVariant(array $doc, string $sectionId, string $variant): array
    {
        $node = &self::slot($doc, $sectionId);
        $node['variant'] = $variant;
        unset($node);

        return $doc;
    }

    public static function applySettings(array $doc, string $sectionId, array $settings): array
    {
        self::assertItems($settings);
        $node = &self::slot($doc, $sectionId);
        $node['settings'] = $settings;
        unset($node);

        return $doc;
    }

    public static function setAxis(array $doc, string $sectionId, string $axis, string $value): array
    {
        if (!in_array($value, AxisSchema::options($axis), true)) {
            throw SectionDocumentException::of(["overrides.{$axis}" => 'unknown']);
        }

        $node = &self::slot($doc, $sectionId);
        $flat = RecipeSchema::flatten($node['overrides'] ?? null);
        $flat[$axis] = $value;
        $node['overrides'] = RecipeSchema::overrides($flat);
        unset($node);

        return $doc;
    }

    public static function resetAxis(array $doc, string $sectionId, string $axis): array
    {
        $node = &self::slot($doc, $sectionId);
        $overrides = RecipeResolver::without($node['overrides'] ?? null, $axis);

        if ($overrides === []) {
            unset($node['overrides']);
        } else {
            $node['overrides'] = $overrides;
        }
        unset($node);

        return $doc;
    }

    public static function applyPreset(array $doc, string $sectionId, string $key, string $version): array
    {
        $preset = RecipeSchema::preset(['key' => $key, 'version' => $version]);
        if ($preset === null) {
            throw SectionDocumentException::of(['preset' => 'invalid']);
        }

        $node = &self::slot($doc, $sectionId);
        $node['preset'] = $preset;
        unset($node['overrides']);
        unset($node);

        return $doc;
    }

    public static function resetPreset(array $doc, string $sectionId): array
    {
        $node = &self::slot($doc, $sectionId);
        unset($node['preset']);
        unset($node);

        return $doc;
    }

    public static function setVisibility(array $doc, string $sectionId, array $rules): array
    {
        $clean = VisibilityGate::normalize($rules);
        $node = &self::slot($doc, $sectionId);

        // "Visible to everyone" is the absence of rules, not a rule that always
        // passes: keeping the normalized default would make every touched block
        // count as changed and would carry a no-op gate on every render.
        if ($clean === VisibilityGate::normalize([])) {
            unset($node['visibility']);
        } else {
            $node['visibility'] = $clean;
        }

        unset($node);

        return $doc;
    }

    /** Animation presets of one node; an empty set removes the key, like visibility. */
    public static function setMotion(array $doc, string $sectionId, array $motion): array
    {
        $clean = MotionSpec::normalize($motion);
        $node = &self::slot($doc, $sectionId);

        if ($clean === []) {
            unset($node['motion']);
        } else {
            $node['motion'] = $clean;
        }

        unset($node);

        return $doc;
    }

    public static function updateMeta(array $doc, array $meta): array
    {
        $doc['meta'] = [
            'title' => DocumentNormalizer::text($meta['title'] ?? $doc['meta']['title'] ?? ''),
            // array_key_exists, not ??: an explicit null means "no address yet"
            // and must be able to clear a slug the author typed earlier.
            'slug' => array_key_exists('slug', $meta) ? $meta['slug'] : $doc['meta']['slug'] ?? null,
            // Keys the caller did not send (or sent as null) keep their value: the page
            // settings form and the SEO panel each write only their own part.
            'seo' => array_replace(
                is_array($doc['meta']['seo'] ?? null) ? $doc['meta']['seo'] : [],
                array_filter(is_array($meta['seo'] ?? null) ? $meta['seo'] : [], static fn($v): bool => $v !== null),
                [
                    'description' => DocumentNormalizer::text(
                        $meta['seo']['description'] ?? $doc['meta']['seo']['description'] ?? '',
                    ),
                ],
            ),
            'css' => DocumentNormalizer::text($meta['css'] ?? $doc['meta']['css'] ?? ''),
        ];

        return $doc;
    }

    /**
     * Author-owned appearance of one node. Values are stored raw and
     * vetted by DocumentNormalizer on write — one sanitizer, one place.
     */
    public static function setNodeStyle(array $doc, string $sectionId, ?string $classes, ?string $css): array
    {
        $node = &self::slot($doc, $sectionId);

        if ($classes !== null) {
            $node['classes'] = $classes;
        }

        if ($css !== null) {
            $node['css'] = $css;
        }
        unset($node);

        return $doc;
    }

    /** Document without the node — for computing a drop index free of the dragged node. */
    public static function without(array $doc, string $sectionId): array
    {
        return TreePath::locate($doc, $sectionId) === null ? $doc : self::detach($doc, $sectionId)[0];
    }

    /** Node by id, tree-wide. @throws SectionDocumentException */
    public static function entry(array $doc, string $sectionId): array
    {
        $node = TreePath::node($doc, $sectionId);

        if ($node === null) {
            throw SectionDocumentException::of(['section' => 'not_found']);
        }

        return $node;
    }

    public static function locked(array $entry): bool
    {
        return !empty($entry['system']);
    }

    /** System nodes may not vanish anywhere in the tree, not just at the root. */
    public static function assertSystemIntact(array $before, array $after): void
    {
        $kept = [];
        TreePath::walk($after, static function (array $node) use (&$kept): void {
            $id = $node['id'] ?? null;
            if (is_string($id)) {
                $kept[$id] = true;
            }
        });

        $missing = false;
        TreePath::walk($before, static function (array $node) use ($kept, &$missing): void {
            if (self::locked($node) && !isset($kept[(string) ( $node['id'] ?? '' )])) {
                $missing = true;
            }
        });

        if ($missing) {
            throw SectionDocumentException::of(['section' => 'locked']);
        }
    }

    /** Root capacity; nested containers are capped by MAX_CHILDREN instead. */
    public static function roomOf(array $doc): int
    {
        return isset($doc['meta']) ? DocumentNormalizer::MAX_SECTIONS : DocumentNormalizer::MAX_ZONE_SECTIONS;
    }

    /** @return array{0: array, 1: array} document without the node, and the node */
    private static function detach(array $doc, string $sectionId): array
    {
        $path = TreePath::require($doc, $sectionId);
        $index = $path[count($path) - 1];

        $list = &TreePath::listAt($doc, $path);
        $node = $list[$index] ?? [];
        array_splice($list, $index, 1);
        unset($list);

        return [$doc, is_array($node) ? $node : []];
    }

    /** @return array reference to the node itself */
    private static function &slot(array &$doc, string $sectionId): array
    {
        $path = TreePath::require($doc, $sectionId);
        $list = &TreePath::listAt($doc, $path);
        $node = &$list[$path[count($path) - 1]];

        return $node;
    }

    private static function fresh(string $type, array $settings, int $schemaVersion, array $preset = []): array
    {
        self::assertItems($settings);

        $entry = [
            'id' => self::id(),
            'type' => $type,
            'schemaVersion' => $schemaVersion,
            'variant' => 'default',
            'settings' => $settings,
            'hidden' => false,
        ];

        $stamp = RecipeSchema::preset($preset);

        return $stamp === null ? $entry : $entry + ['preset' => $stamp];
    }

    /** Fresh ids for a whole subtree — a duplicate must not reuse a single id. */
    private static function reid(array $node): array
    {
        $node['id'] = self::id();

        $children = $node[TreePath::CHILDREN] ?? null;
        if (is_array($children)) {
            $node[TreePath::CHILDREN] = array_map(static fn(mixed $child): mixed => is_array($child)
                ? self::reid($child)
                : $child, array_values($children));
        }

        return $node;
    }

    /** @return list<array> flat list of a subtree */
    private static function flatten(array $node): array
    {
        $out = [$node];

        foreach (TreePath::childrenOf($node) as $child) {
            $out = [...$out, ...self::flatten($child)];
        }

        return $out;
    }

    private static function id(): string
    {
        return 's_' . bin2hex(random_bytes(4));
    }

    private static function assertRoom(array $doc, string $parentId, int $adding = 1): void
    {
        if (( TreePath::count($doc) + $adding ) > DocumentNormalizer::MAX_NODES) {
            throw SectionDocumentException::tooMany('sections', DocumentNormalizer::MAX_NODES);
        }

        if ($parentId === '') {
            if (( count($doc['sections'] ?? []) + $adding ) > self::roomOf($doc)) {
                throw SectionDocumentException::tooMany('sections', self::roomOf($doc));
            }

            return;
        }

        $path = TreePath::require($doc, $parentId);
        if (count($path) >= DocumentNormalizer::MAX_DEPTH) {
            throw SectionDocumentException::of(['children' => 'too_deep']);
        }

        $parent = TreePath::at($doc, $path) ?? [];
        if (( count(TreePath::childrenOf($parent)) + $adding ) > DocumentNormalizer::MAX_CHILDREN) {
            throw SectionDocumentException::tooMany('children', DocumentNormalizer::MAX_CHILDREN);
        }
    }

    /** @param list<int> $path path of the node being duplicated */
    private static function assertRoomAt(array $doc, array $path, int $adding): array
    {
        $parentId = count($path) > 1 ? (string) ( TreePath::at($doc, array_slice($path, 0, -1))['id'] ?? '' ) : '';

        self::assertRoom($doc, $parentId, $adding);

        return $doc;
    }

    private static function assertItems(array $settings): void
    {
        foreach ($settings as $key => $value) {
            if (is_array($value) && count($value) > DocumentNormalizer::MAX_ITEMS) {
                throw SectionDocumentException::tooMany('settings.' . $key, DocumentNormalizer::MAX_ITEMS);
            }
        }
    }

    private static function assertUnlocked(array $doc, string $sectionId): void
    {
        if (self::locked(self::entry($doc, $sectionId))) {
            throw SectionDocumentException::of(['section' => 'locked']);
        }
    }
}
