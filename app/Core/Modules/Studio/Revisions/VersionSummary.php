<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Studio\Site\PendingChanges;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;

/**
 * What a version changed against the previous one, per layer and per page; computed once, when the version is stored.
 */
final class VersionSummary
{
    /**
     * @param array $state `{layers, docs?}`
     * @param array|null $previous the version before it, null = the first version
     * @return array{first: bool, layers: array<string, int>, pages: list<array{id: int, name: string, blocks: int, state: string}>}
     */
    public static function of(array $state, ?array $previous): array
    {
        $layers = [];

        foreach (SiteLayers::LAYERS as $layer) {
            $count = PendingChanges::count(
                $layer,
                self::layer($layer, $state['layers'][$layer] ?? null),
                self::layer($layer, $previous['layers'][$layer] ?? null),
            );

            if ($count > 0) {
                $layers[$layer] = $count;
            }
        }

        // Versions stored before page documents were kept cannot say what a page changed.
        $pages = $previous !== null && is_array($previous['docs'] ?? null)
            ? self::pages(self::docs($state), self::docs($previous))
            : [];

        return ['first' => $previous === null, 'layers' => $layers, 'pages' => $pages];
    }

    /**
     * @param array<int, array{name: string, doc: array}> $now
     * @param array<int, array{name: string, doc: array}> $before
     * @return list<array{id: int, name: string, blocks: int, state: string}>
     */
    private static function pages(array $now, array $before): array
    {
        $out = [];

        foreach ($now + $before as $id => $page) {
            $state = match (true) {
                !isset($before[$id]) => 'added',
                !isset($now[$id]) => 'removed',
                default => 'changed',
            };
            $blocks = self::blocks($now[$id]['doc'] ?? [], $before[$id]['doc'] ?? []);

            if ($state !== 'changed' || $blocks > 0) {
                $out[] = ['id' => $id, 'name' => $page['name'], 'blocks' => $blocks, 'state' => $state];
            }
        }

        return $out;
    }

    /** Blocks added, removed or edited, plus one for the page's own title/SEO. */
    public static function blocks(array $now, array $before): int
    {
        $a = self::flat($now);
        $b = self::flat($before);
        $changed = 0;

        foreach (array_keys($a + $b) as $id) {
            if (( $a[$id] ?? null ) !== ( $b[$id] ?? null )) {
                $changed++;
            }
        }

        return $changed + ( ( $now['meta'] ?? null ) !== ( $before['meta'] ?? null ) ? 1 : 0 );
    }

    /** @return array<int, array{name: string, doc: array}> */
    public static function docs(array $state): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored snapshot is untyped JSON
        foreach (is_array($state['docs'] ?? null) ? $state['docs'] : [] as $id => $page) {
            if (is_array($page) && is_array($page['doc'] ?? null)) {
                $out[(int) $id] = [
                    'name' => is_string($page['name'] ?? null) ? $page['name'] : '',
                    'doc' => $page['doc'],
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, string> block id => its own data (children excluded)
     * @mago-ignore analysis:mixed-assignment — documents are untyped JSON, narrowed below
     */
    private static function flat(array $doc): array
    {
        $out = [];
        $stack = is_array($doc['sections'] ?? null) ? $doc['sections'] : [];

        while ($stack !== []) {
            $block = array_pop($stack);

            if (!is_array($block)) {
                continue;
            }

            $children = $block[TreePath::CHILDREN] ?? [];
            unset($block[TreePath::CHILDREN]);
            $out[is_scalar($block['id'] ?? null) ? (string) $block['id'] : md5(serialize($block))] = serialize($block);

            foreach (is_array($children) ? $children : [] as $child) {
                $stack[] = $child;
            }
        }

        return $out;
    }

    private static function layer(string $layer, mixed $value): array|string
    {
        if (is_array($value)) {
            return $layer === 'theme' ? SkinPublisher::strip($value) : $value;
        }

        return is_string($value) ? $value : SiteLayers::blank($layer);
    }
}
