<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services\Concerns;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Markdown\Parser;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;

trait ConvertsLegacyBlocks
{
    /** @param array<string, mixed> $row accumulator for sections/skipped/missing */
    private function fillConversion(Page $page, array &$row): void
    {
        $conversion = $this->convertSections($page);
        $row['sections'] = count($conversion[0]);
        $row['skipped_widgets'] = $conversion[1];
        $row['missing_widgets'] = $conversion[2];
    }

    /**
     * Page snapshot document: meta from legacy SEO fields, sections from blocks
     * in (y,x) order.
     *
     * @param array<string, mixed> $row accumulator for skipped/missing in the report
     * @return array{version: int, meta: array{title: string, slug: string|null, seo: array{description: string}}, sections: list<array<string, mixed>>}
     */
    private function buildDocument(Page $page, array &$row): array
    {
        $sections = $this->convertSections($page)[0];

        return [
            'version' => 1,
            'meta' => [
                // Section pages are single-language: keep the default-language text, not the JSON map.
                'title' => transValue($page->title, LocaleText::defaultLocale()),
                'slug' => self::routeToSlug($page->route),
                'seo' => ['description' => transValue($page->description, LocaleText::defaultLocale())],
            ],
            'sections' => $sections,
        ];
    }

    /**
     * Blocks → sections, in deterministic (y,x) order; blocks sharing gridstack rows become columns.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<string>} [sections, skippedWidgets, missingWidgets]
     */
    private function convertSections(Page $page): array
    {
        $placed = [];
        $skipped = [];
        $missing = [];

        foreach ($this->orderedBlocks($page) as $block) {
            $grid = self::gridOf($block);
            $widget = $block->getWidget();
            if ($widget === 'Content') {
                $skipped[] = 'Content'; // legacy-theme layout slot
                continue;
            }

            $settings = json_decode($block->getSettings(), true); // @mago-expect analysis:mixed-assignment — json_decode returns mixed
            $settings = is_array($settings) ? $settings : [];
            $conditions = json_decode($block->getConditions() ?? '', true); // @mago-expect analysis:mixed-assignment — json_decode returns mixed
            $conditions = is_array($conditions) ? $conditions : null;
            $permissions = $this->blockPermissionNames($block);

            // A native section has no block conditions or permissions: a gated block stays legacy-widget.
            $converted =
                $conditions === null && $permissions === []
                    ? $this->converters->convert($widget, $settings, $block)
                    : null;
            if ($converted !== null) {
                $placed[] = [$converted + ['id' => 'cv_' . $block->getId(), 'variant' => 'default'], $grid];
                continue;
            }

            if ($widget !== 'Editor' && $this->widgets->getWidget($widget) === null) {
                $missing[] = $widget; // still convert (payload is preserved)
            }

            if ($widget === 'Editor' && $conditions === null && $permissions === []) {
                // rich content → rich-text ONLY without block conditions/permissions
                // markdown→HTML with the same parser the widget used
                $content = transValue($settings['content'] ?? '', LocaleText::defaultLocale());
                $html = $content === '' ? '' : ( new Parser() )->parse($content, true, false);
                if (trim($html) === '') {
                    // empty Editor (settings '{}') — no content, rich-text needs
                    // content: skip with a report mark
                    $skipped[] = 'Editor(empty)';
                    continue;
                }
                $placed[] = [
                    [
                        'id' => 'rt_' . $block->getId(),
                        'type' => 'rich-text',
                        'variant' => 'default',
                        'settings' => ['content' => $html],
                    ],
                    $grid,
                ];
                continue;
            }

            $placed[] = [
                [
                    'id' => 'lw_' . $block->getId(),
                    'type' => 'legacy-widget',
                    'variant' => 'default',
                    'settings' => array_filter(
                        [
                            'widget' => $widget,
                            'settings' => $settings,
                            'conditions' => $conditions,
                            'permissions' => $permissions === [] ? null : $permissions,
                        ],
                        static fn($value) => $value !== null,
                    ),
                ],
                $grid,
            ];
        }

        return [
            self::withinSectionLimit(self::intoRows($placed)),
            array_values(array_unique($skipped)),
            array_values(array_unique($missing)),
        ];
    }

    /**
     * Blocks whose gridstack rows overlap form one band; a band of several columns becomes a `layout.row`,
     * a column of several blocks a `layout.stack`. A legacy home page is mostly side-by-side counters,
     * one section per block would not fit the page section limit.
     *
     * @param list<array{0: array<string, mixed>, 1: array{x: int, y: int, w: int, h: int}}> $placed in (y,x) order
     * @return list<array<string, mixed>>
     */
    private static function intoRows(array $placed): array
    {
        $bands = [];
        $bottom = null;
        foreach ($placed as $item) {
            if ($bottom === null || $item[1]['y'] >= $bottom) {
                $bands[] = [];
            }
            $bands[array_key_last($bands)][] = $item;
            $bottom = max($bottom ?? 0, $item[1]['y'] + $item[1]['h']);
        }

        $sections = [];
        foreach ($bands as $band) {
            if ($band !== []) {
                array_push($sections, ...self::bandSections($band));
            }
        }

        return $sections;
    }

    /**
     * Still over the page limit (a test home stuffed with full-width widgets): consecutive single sections
     * go into stacks, only as many as the limit needs, so the order and the look stay.
     *
     * @param list<array<string, mixed>> $sections
     * @return list<array<string, mixed>>
     */
    private static function withinSectionLimit(array $sections): array
    {
        $excess = count($sections) - DocumentNormalizer::MAX_SECTIONS;
        if ($excess <= 0) {
            return $sections;
        }

        $runs = [];
        $run = [];
        foreach ($sections as $section) {
            $container = in_array($section['type'] ?? null, ['layout.row', 'layout.stack'], true);
            if ($run !== [] && ( $container || count($run) === 12 )) {
                $runs[] = $run;
                $run = [];
            }
            if ($container) {
                $runs[] = [$section];

                continue;
            }
            $run[] = $section;
        }
        if ($run !== []) {
            $runs[] = $run;
        }

        $fitted = [];
        foreach ($runs as $run) {
            $take = min(count($run), $excess + 1);
            if ($take > 1) {
                $fitted[] = [
                    'id' => 'stk_' . $run[0]['id'],
                    'type' => 'layout.stack',
                    'variant' => 'default',
                    'settings' => [],
                    'children' => array_slice($run, 0, $take),
                ];
                $excess -= $take - 1;
                $run = array_slice($run, $take);
            }
            array_push($fitted, ...$run);
        }

        return $fitted;
    }

    /**
     * @param non-empty-list<array{0: array<string, mixed>, 1: array{x: int, y: int, w: int, h: int}}> $band
     * @return list<array<string, mixed>>
     */
    private static function bandSections(array $band): array
    {
        if (count($band) === 1) {
            return [$band[0][0]];
        }

        $columns = [];
        foreach ($band as $item) {
            foreach ($columns as $i => $column) {
                if (
                    $item[1]['x'] < ( $column['x'] + $column['w'] )
                    && $column['x'] < ( $item[1]['x'] + $item[1]['w'] )
                ) {
                    $columns[$i] = [
                        'x' => $column['x'],
                        'w' => max($column['w'], $item[1]['x'] + $item[1]['w'] - $column['x']),
                        'items' => [...$column['items'], $item[0]],
                    ];

                    continue 2;
                }
            }
            $columns[] = ['x' => $item[1]['x'], 'w' => $item[1]['w'], 'items' => [$item[0]]];
        }
        array_multisort(array_column($columns, 'x'), $columns);

        $tooTall = array_filter($columns, static fn(array $column): bool => count($column['items']) > 12);
        if (count($columns) === 1 || $tooTall !== []) {
            return array_column($band, 0);
        }

        $rows = [];
        foreach (array_chunk($columns, 4) as $chunk) {
            $children = array_map(static fn(array $column): array => (
                count($column['items']) === 1
                    ? $column['items'][0]
                    : [
                        'id' => 'stk_' . $column['items'][0]['id'],
                        'type' => 'layout.stack',
                        'variant' => 'default',
                        'settings' => [],
                        'children' => $column['items'],
                    ]
            ), $chunk);
            $rows[] = count($children) === 1
                ? $children[0]
                : [
                    'id' => 'row_' . $children[0]['id'],
                    'type' => 'layout.row',
                    'variant' => 'default',
                    'settings' => ['ratio' => self::ratioOf(array_column($chunk, 'w'))],
                    'children' => $children,
                ];
        }

        return $rows;
    }

    /** @param list<int> $widths */
    private static function ratioOf(array $widths): string
    {
        if (count($widths) !== 2) {
            return 'even';
        }

        $share = $widths[0] / max(1, $widths[0] + $widths[1]);
        $distance = array_map(static fn(float $value): float => abs($share - $value), [
            'even' => 0.5,
            '60-40' => 0.6,
            '40-60' => 0.4,
            '70-30' => 0.7,
            '30-70' => 0.3,
        ]);
        asort($distance);

        return (string) array_key_first($distance);
    }

    /** @return array{x: int, y: int, w: int, h: int} */
    private static function gridOf(PageBlock $block): array
    {
        $grid = json_decode($block->gridstack, true); // @mago-expect analysis:mixed-assignment — json_decode returns mixed
        $grid = is_array($grid) ? $grid : [];

        return [
            'x' => (int) ( $grid['x'] ?? 0 ),
            'y' => (int) ( $grid['y'] ?? 0 ),
            'w' => max(1, (int) ( $grid['w'] ?? 12 )),
            'h' => max(1, (int) ( $grid['h'] ?? 1 )),
        ];
    }

    /**
     * Blocks in deterministic (y,x) order, as the legacy render orders them without re-packing coordinates.
     *
     * @return list<PageBlock>
     */
    private function orderedBlocks(Page $page): array
    {
        $blocks = [];
        foreach ($page->blocks as $block) { // @mago-expect analysis:mixed-assignment — Page::$blocks has no generic
            if ($block instanceof PageBlock) {
                $blocks[] = $block;
            }
        }

        usort($blocks, static function (PageBlock $a, PageBlock $b): int {
            $aGrid = self::gridOf($a);
            $bGrid = self::gridOf($b);

            return [$aGrid['y'], $aGrid['x']] <=> [$bGrid['y'], $bGrid['x']];
        });

        return $blocks;
    }

    /** @return list<string>|null legacy page permission names (null = none) */
    private function pagePermissionNames(Page $page): ?array
    {
        $names = [];
        foreach ($page->permissions as $permission) { // @mago-expect analysis:mixed-assignment — Page::$permissions has no generic
            if ($permission instanceof Permission && $permission->name !== '') {
                $names[] = $permission->name;
            }
        }

        return $names === [] ? null : $names;
    }

    /** @return list<string> legacy block permission names */
    private function blockPermissionNames(PageBlock $block): array
    {
        $names = [];
        try {
            foreach ($block->getPermissions() as $permission) { // @mago-expect analysis:mixed-assignment — getPermissions(): array has no generic
                if ($permission instanceof Permission && $permission->name !== '') {
                    $names[] = $permission->name;
                }
            }
        } catch (\Throwable) {
            // pivot may not have loaded — block permissions then unknown;
            // safer to treat the block as gated (goes to legacy-widget)
            $names = ['__unknown__'];
        }

        return $names;
    }
}
