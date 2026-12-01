<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell;

use Flute\Core\Support\UrlSupport;

/**
 * navbar()->all() as template rows: items, children and links, which BlockModel::flatten does not keep.
 * Every row carries every key: fill() reads a missing key from the parent row.
 */
final class NavItems
{
    /** @return list<array<string, mixed>> */
    public static function tree(array $items): array
    {
        return array_values(array_map(self::item(...), array_filter($items, 'is_array')));
    }

    private static function item(array $item): array
    {
        $children = array_values(array_map(self::child(...), array_filter($item['children'] ?? [], 'is_array')));
        $sections = count(array_filter($children, static fn(array $c): bool => $c['has_links'] === '1'));
        $open = self::opens($item);

        return (
            [
                'children' => $children,
                'has_children' => $children === [] ? '' : '1',
                'grid_class' => $sections > 0
                    ? 'has-sections dd-cols-' . min($sections, 4)
                    : 'cols-' . ( count($children) > 6 ? 2 : 1 ),
                'open_class' => $open ? 'is-open' : '',
                'trigger_class' => $open ? 'has-active' : '',
                'expanded' => $open ? 'true' : 'false',
            ] + self::link($item)
        );
    }

    private static function child(array $child): array
    {
        $links = array_values(array_map(self::link(...), array_filter($child['children'] ?? [], 'is_array')));

        return ['links' => $links, 'has_links' => $links === [] ? '' : '1'] + self::link($child);
    }

    private static function link(array $item): array
    {
        $url = (string) ( $item['url'] ?? '' );

        return [
            'id' => (string) ( $item['id'] ?? '' ),
            'title' => (string) transValue($item['title'] ?? ''),
            'description' => (string) transValue($item['description'] ?? ''),
            'url' => UrlSupport::external($url) ?? (string) url($url),
            'icon' => (string) ( $item['icon'] ?? '' ),
            'target' => empty($item['new_tab']) ? '_self' : '_blank',
            'active_class' => $url !== '' && is_active($url) ? 'active' : '',
            'icon_class' => ( $item['icon'] ?? '' ) !== '' ? 'navbar-dropdown__menu-link--icon' : '',
            'children' => [],
            'has_children' => '',
            'links' => [],
            'has_links' => '',
            'grid_class' => '',
            'open_class' => '',
            'trigger_class' => '',
            'expanded' => 'false',
        ];
    }

    /** Same rule as the sidebar view: a group is open when any descendant is the current page. */
    private static function opens(array $item): bool
    {
        foreach ($item['children'] ?? [] as $child) {
            if (is_array($child) && ( is_active((string) ( $child['url'] ?? '' )) || self::opens($child) )) {
                return true;
            }
        }

        return false;
    }
}
