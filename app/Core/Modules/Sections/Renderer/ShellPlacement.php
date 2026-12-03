<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * Where a frame block goes: its region in the zone, whether the frame shows it
 * (`show`), its light wrapper, and that it never sits in a page document.
 */
final class ShellPlacement
{
    public const REGIONS = ['start', 'center', 'end', 'controls'];

    private const SHOW = '/^([a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)*)(!?=)([A-Za-z0-9_-]*)$/';

    private const BOOST = ' hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true"';

    /**
     * @param \Closure(string): mixed $frame frame value by key
     * @return array<string, list<array>>
     */
    public static function regions(array $nodes, \Closure $frame): array
    {
        $out = array_fill_keys(self::REGIONS, []);

        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            if (!self::shows(is_string($settings['show'] ?? null) ? $settings['show'] : '', $frame)) {
                continue;
            }

            $region = $settings['region'] ?? '';
            $out[in_array($region, self::REGIONS, true) ? $region : 'start'][] = $node;
        }

        return $out;
    }

    /**
     * `key=value` / `key!=value` against a frame setting; toggles read `on`/`off`.
     * Empty = always. Malformed = never: a typo must not show both layouts' blocks.
     *
     * @param \Closure(string): mixed $frame
     */
    public static function shows(string $show, \Closure $frame): bool
    {
        $show = trim($show);

        if ($show === '') {
            return true;
        }

        if (preg_match(self::SHOW, $show, $m) !== 1) {
            return false;
        }

        $value = $frame($m[1]);
        $actual = is_bool($value) ? ( $value ? 'on' : 'off' ) : ( is_scalar($value) ? (string) $value : null );

        if ($actual === null) {
            return false;
        }

        return ( $actual === $m[3] ) === ( $m[2] === '=' );
    }

    /**
     * No `<section>`, no axes: a flex bar or a list keeps its own items. Empty output renders nothing.
     * `fs-v-<variant>` is what a variant fork's CSS is scoped to.
     */
    public static function wrap(
        string $id,
        string $key,
        string $inner,
        bool $boost = true,
        string $variant = 'default',
    ): string {
        if (trim($inner) === '') {
            return '';
        }

        $id = htmlspecialchars($id, ENT_QUOTES);

        return (
            '<div class="fs-shell fs-v-'
            . htmlspecialchars($variant, ENT_QUOTES)
            . '" id="'
            . $id
            . '" data-fs-id="'
            . $id
            . '" data-fs-block="'
            . htmlspecialchars($key, ENT_QUOTES)
            . '" style="display:contents"'
            . ( $boost ? '' : ' hx-boost="false"' )
            . '>'
            . $inner
            . '</div>'
        );
    }

    public static function region(string $zone, string $region, string $html, bool $boost): string
    {
        return (
            '<div class="fs-region" data-fs-zone="'
            . htmlspecialchars($zone, ENT_QUOTES)
            . '" data-fs-region="'
            . htmlspecialchars($region, ENT_QUOTES)
            . '" style="display:contents"'
            . ( $boost ? self::BOOST : '' )
            . '>'
            . $html
            . '</div>'
        );
    }

    /** The first node wrapper (same id as on the page) replaces the old one out of band. */
    public static function oob(string $html): string
    {
        return (string) preg_replace('/<div (?=class="fs-shell\b)/', '<div hx-swap-oob="true" ', $html, 1);
    }

    /** Shell blocks bring their own look: a render of only them loads no section stylesheet. */
    public static function onlyShell(array $nodes, SectionRegistry $registry): bool
    {
        foreach ($nodes as $node) {
            $class = is_array($node) ? $registry->get((string) ( $node['type'] ?? '' )) : null;

            if ($class !== null && $class::meta()->category !== SectionMeta::SHELL) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> document paths of shell blocks — the frame belongs to zones, never to a page */
    public static function misplaced(array $nodes, SectionRegistry $registry, string $path = 'sections'): array
    {
        $out = [];

        foreach ($nodes as $i => $node) {
            if (!is_array($node)) {
                continue;
            }

            $class = $registry->get((string) ( $node['type'] ?? '' ));

            if ($class !== null && $class::meta()->category === SectionMeta::SHELL) {
                $out[] = "{$path}.{$i}";
            }

            array_push($out, ...self::misplaced(TreePath::childrenOf($node), $registry, "{$path}.{$i}.children"));
        }

        return $out;
    }
}
