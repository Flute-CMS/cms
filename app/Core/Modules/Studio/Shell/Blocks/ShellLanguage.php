<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** Variants keep the dropdown ids the theme styles: header `navbar-langs`, footer `langs`. */
final class ShellLanguage extends ShellBlock
{
    private const PLACEMENTS = ['bottom-end', 'bottom-start', 'top-end', 'top-start'];

    protected static function name(): string
    {
        return 'language';
    }

    protected static function icon(): string
    {
        return 'tb.outline.language';
    }

    protected static function region(): string
    {
        return 'end';
    }

    protected static function settings(): array
    {
        return [
            Field::select('placement')
                ->options(self::placements(self::PLACEMENTS))
                ->default('bottom-end')
                ->label('studio-shell.fields.placement'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'footer'];
    }

    public static function shown(array $settings, string $variant): bool
    {
        return count((array) config('lang.available')) > 1;
    }

    /** `?lang=` switches the locale server-side: the page must load in full. */
    public static function boost(): bool
    {
        return false;
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-dropdown-open', 'data-dropdown'], optional: [
            'data-dropdown-placement',
            'data-tooltip',
        ]);
    }

    public static function model(array $settings, array $data): array
    {
        $current = (string) app()->getLang();
        $locales = [];

        foreach ((array) config('lang.available') as $lang) {
            $lang = (string) $lang;
            $active = $lang === $current;
            $locales[] = [
                'code' => $lang,
                'name' => __('langs.' . $lang),
                'flag' => (string) LocaleText::flag($lang),
                // a template href must be a path: the view's bare `?lang=` would be filled as `#`
                'url' => request()->getBaseUrl() . request()->getPathInfo() . '?' . http_build_query(['lang' => $lang]),
                'active' => $active ? '1' : '',
                'active_class' => $active ? 'active' : '',
                'current' => $active ? 'page' : 'false',
            ];
        }

        return [
            'name' => __('langs.' . $current),
            'flag' => (string) LocaleText::flag($current),
            'label' => __('def.language') . ': ' . __('langs.' . $current),
            'tooltip' => __('def.language'),
            'menu_label' => __('def.language_select'),
            'placement' => (string) ( $settings['placement'] ?? 'bottom-end' ),
            'locales' => $locales,
        ];
    }
}
