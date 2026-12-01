<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;

/**
 * The picker's rows: each listed block and each look it ships (`blocks()`), then grouped and sorted with the owner's forked variants (`palette()`).
 */
final class StudioTools
{
    /** A few words on what the block is for, or '' when the catalog has none. */
    public static function hint(string $type): string
    {
        $key = 'sections.studio.hints.' . str_replace('.', '_', $type);
        $hint = __($key);

        return $hint === $key ? '' : $hint;
    }

    /**
     * @return list<array<string, string>>
     *
     * @mago-ignore analysis:mixed-method-access,invalid-iterator,mixed-assignment,mixed-array-access — container service, catalog rows are plain arrays
     */
    public static function blocks(): array
    {
        $out = [];
        $looks = [];

        foreach (app(BlockCatalog::class)->palette(true) as $entry) {
            $type = (string) $entry['type'];
            $row = [
                'type' => $type,
                // An authored component is its own row: the preset names it (BlockCatalog::palette).
                'preset' => (string) ( $entry['preset'] ?? '' ),
                'label' => (string) $entry['label'],
                'icon' => (string) $entry['icon'],
                'hint' => self::hint($type),
            ];
            $out[] = $row;

            foreach ($entry['presets'] ?? [] as $look) {
                if (is_array($look) && ( $look['key'] ?? '' ) !== '') {
                    $looks[] = [
                        'type' => $type,
                        'preset' => (string) $look['key'],
                        'label' => (string) ( $look['label'] ?? '' ),
                        'icon' => $row['icon'],
                        'hint' => $row['label'],
                    ];
                }
            }
        }

        return [...$out, ...$looks];
    }

    /**
     * Picker rows and each forked variant (`type@name` the type does not ship), sorted into BlockCatalog::GROUPS order.
     *
     * @param array<string, array<string, mixed>> $types
     * @return list<array<string, string>>
     */
    public static function palette(array $types): array
    {
        $catalog = app(BlockCatalog::class);
        $rows = [...self::blocks(), ...self::forks($types, app(BlockOverrideRenderer::class))];
        $out = [];

        // A fork's own `variant` must survive the union: only the defaults go on the right.
        foreach ($rows as $row) {
            $out[] = [
                'category' => $catalog->group($row['type'], $row['preset'] ?? '', ( $row['variant'] ?? '' ) !== ''),
                'keywords' => BlockCatalog::keywords($row['type']),
            ]
            + $row
            + ['variant' => ''];
        }

        $order = array_flip(BlockCatalog::GROUPS);
        $at = static fn(array $row): array => [
            $order[$row['category']] ?? count($order),
            BlockCatalog::rank($row['type']),
        ];
        usort($out, static fn(array $a, array $b): int => $at($a) <=> $at($b));

        return $out;
    }

    /**
     * Each forked variant (`type@name` the type does not ship) of a listed type, as a saved row.
     *
     * @param array<string, array<string, mixed>> $types
     * @return list<array<string, string>>
     */
    public static function forks(array $types, BlockOverrides $overrides): array
    {
        $out = [];

        foreach ($types as $type => $meta) {
            if (!BlockCatalog::listed((string) $type)) {
                continue;
            }

            $own = is_array($meta['variants'] ?? null) ? $meta['variants'] : [];

            foreach ($overrides->variants((string) $type) as $name => $label) {
                if (!array_key_exists($name, $own)) {
                    $out[] = [
                        'type' => (string) $type,
                        'preset' => '',
                        'variant' => (string) $name,
                        'label' => (string) $label,
                        'hint' => (string) ( $meta['label'] ?? '' ),
                        'icon' => (string) ( $meta['icon'] ?? '' ),
                        'category' => 'saved',
                    ];
                }
            }
        }

        return $out;
    }
}
