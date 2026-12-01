<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;
use Flute\Core\Support\UrlSupport;

final class ShellSocials extends ShellBlock
{
    protected static function name(): string
    {
        return 'socials';
    }

    protected static function icon(): string
    {
        return 'sl.linear.share';
    }

    /** default = footer row, sidebar = the sidebar footer's icon buttons */
    public static function variants(): array
    {
        return ['default', 'sidebar'];
    }

    public static function shown(array $settings, string $variant): bool
    {
        return footer()->socials()->all() !== [];
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(optional: ['data-tooltip', 'data-tooltip-placement']);
    }

    public static function model(array $settings, array $data): array
    {
        $items = [];

        foreach (footer()->socials()->all() as $social) {
            $url = (string) $social->url;
            $items[] = [
                'name' => (string) transValue($social->name),
                'url' => UrlSupport::external($url) ?? (string) url($url),
                'icon' => (string) $social->icon,
            ];
        }

        return ['label' => __('def.socials'), 'items' => $items];
    }

    public static function about(string $slot = ''): ?array
    {
        $names = [];

        foreach (footer()->socials()->all() as $social) {
            $names[] = (string) transValue($social->name);
        }

        return self::kept(
            'studio-shell.about.socials',
            $names,
            '/admin/socials',
            'admin.socials',
            'studio-shell.about.edit_socials',
        );
    }
}
