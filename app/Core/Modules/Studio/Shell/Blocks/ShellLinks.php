<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** Footer link columns (Admin → Footer). */
final class ShellLinks extends ShellBlock
{
    protected static function name(): string
    {
        return 'links';
    }

    protected static function icon(): string
    {
        return 'tb.outline.layout-columns';
    }

    protected static function region(): string
    {
        return 'center';
    }

    public static function shown(array $settings, string $variant): bool
    {
        return footer()->all() !== [];
    }

    public static function model(array $settings, array $data): array
    {
        $row = static fn(array $item): array => [
            'title' => trim(strip_tags((string) transValue($item['title'] ?? ''))),
            'url' => (string) ( $item['url'] ?? '' ),
            'icon' => (string) ( $item['icon'] ?? '' ),
            'target' => empty($item['new_tab']) ? '_self' : '_blank',
            'new_tab' => empty($item['new_tab']) ? '' : '1',
            'links' => [],
        ];
        $columns = [];

        foreach (footer()->all() as $item) {
            $columns[] = ['links' => array_map($row, $item['children'] ?? [])] + $row($item);
        }

        return ['columns' => $columns];
    }

    public static function about(string $slot = ''): ?array
    {
        $titles = [];

        foreach (footer()->all() as $item) {
            $titles[] = trim(strip_tags((string) transValue($item['title'] ?? '')));
        }

        return self::kept(
            'studio-shell.about.links',
            $titles,
            '/admin/structure/footer',
            'admin.footer.view',
            'studio-shell.about.edit_links',
        );
    }
}
