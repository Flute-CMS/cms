<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\NavItems;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

final class ShellNavMenu extends ShellBlock
{
    protected static function name(): string
    {
        return 'nav-menu';
    }

    protected static function icon(): string
    {
        return 'sl.linear.list';
    }

    protected static function region(): string
    {
        return 'center';
    }

    /** Phones get the drawer or the tab bar instead. */
    public static function shown(array $settings, string $variant): bool
    {
        return !user()->device()->isMobile();
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-nav-link', 'data-nav-group'], optional: [
            'id',
            'data-navbar-morph',
            'data-more-label',
            'data-morph-trigger',
            'data-morph-content',
        ]);
    }

    public static function model(array $settings, array $data): array
    {
        return ['more_label' => __('def.more'), 'items' => NavItems::tree(navbar()->all())];
    }

    public static function about(string $slot = ''): ?array
    {
        $titles = array_map(static fn(array $item): string => (string) $item['title'], NavItems::tree(navbar()->all()));

        return self::kept(
            'studio-shell.about.menu',
            $titles,
            '/admin/structure',
            'admin.navigation.view',
            'studio-shell.about.edit_menu',
        );
    }
}
