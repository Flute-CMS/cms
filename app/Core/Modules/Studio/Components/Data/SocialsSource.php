<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Services\FooterService;

/** The site's social links — the footer's list, through the `socials` block's public projection. */
final class SocialsSource implements ComponentSource
{
    public function key(): string
    {
        return 'socials';
    }

    public function label(): string
    {
        return 'Social links';
    }

    public function description(): string
    {
        return 'the site\'s social links (Discord, Telegram…): name in the visitor\'s language, icon = an engine icon path for <i data-icon="{{icon}}">, url';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return ['name', 'icon', 'url'];
    }

    public function rows(array $params, int $limit): array
    {
        $socials = app(FooterService::class)->socials()->all();

        return self::project(is_array($socials) ? $socials : [], $limit);
    }

    /**
     * @param array<array-key, mixed> $socials
     * @return list<array{name: string, icon: string, url: string}>
     */
    public static function project(array $socials, int $limit): array
    {
        $out = [];

        foreach (array_slice(SocialsSection::projectSocials($socials), 0, $limit) as $social) {
            $out[] = [
                'name' => function_exists('transValue') ? transValue($social['name']) : $social['name'],
                'icon' => $social['icon'],
                'url' => $social['url'],
            ];
        }

        return $out;
    }
}
