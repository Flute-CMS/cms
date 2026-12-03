<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Studio\Shell\ShellBlock;

final class ShellLogo extends ShellBlock
{
    protected static function name(): string
    {
        return 'logo';
    }

    protected static function icon(): string
    {
        return 'sl.linear.gallery-minimalistic';
    }

    /** default = top bar, strip = side layout's bar on small screens, sidebar, footer */
    public static function variants(): array
    {
        return ['default', 'strip', 'sidebar', 'footer'];
    }

    public static function model(array $settings, array $data): array
    {
        $brand = site_brand();
        $description = trim((string) transConfig('app.footer_description'));

        return [
            'name' => $brand['name'],
            'home' => (string) url('/'),
            'logo_dark' => (string) asset($brand['logo']['dark']),
            'logo_light' => (string) asset($brand['logo']['light']),
            'description' => $description === ''
                ? ''
                : trim(html_entity_decode(strip_tags((string) __($description)), ENT_QUOTES | ENT_HTML5)),
        ];
    }
}
