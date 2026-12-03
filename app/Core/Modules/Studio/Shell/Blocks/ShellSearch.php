<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\GlobalSearch\Providers\GlobalSearchServiceProvider;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/**
 * The search opener; the header's widgets slot already carries it (GlobalSearch), so the header seed skips this block.
 */
final class ShellSearch extends ShellBlock
{
    protected static function name(): string
    {
        return 'search';
    }

    protected static function icon(): string
    {
        return 'sl.linear.magnifer';
    }

    protected static function region(): string
    {
        return 'center';
    }

    /** default = header pill, sidebar = the sidebar's search row */
    public static function variants(): array
    {
        return ['default', 'sidebar'];
    }

    public static function shown(array $settings, string $variant): bool
    {
        return GlobalSearchServiceProvider::available();
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-global-search-open'], optional: ['data-sidebar-label', 'data-tooltip']);
    }

    public static function model(array $settings, array $data): array
    {
        return ['label' => __('search_module.ui.search'), 'shortcut' => '⌘K'];
    }
}
