<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\NavItems;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** The sidebar's link tree. `#sidebar-nav` and its overlay stay in the theme: the zone lives inside them. */
final class ShellSidebarMenu extends ShellBlock
{
    protected static function name(): string
    {
        return 'sidebar-menu';
    }

    protected static function icon(): string
    {
        return 'sl.linear.list';
    }

    protected static function region(): string
    {
        return 'center';
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: [
            'data-nav-link',
            'data-sidebar-group',
            'data-sidebar-group-trigger',
            'data-sidebar-submenu',
        ], optional: ['id', 'data-sidebar-label', 'data-sidebar-scroll']);
    }

    public static function model(array $settings, array $data): array
    {
        return ['label' => __('def.menu'), 'items' => NavItems::tree(navbar()->all())];
    }

    public static function about(string $slot = ''): ?array
    {
        return ShellNavMenu::about();
    }

    /** Modules' sidebar widgets (`sidebar-nav` stack). */
    public static function parts(array $settings, array $data, array $children): array
    {
        return ['extra' => (string) view('studio::shell.stack', ['name' => 'sidebar-nav'])->render()];
    }
}
