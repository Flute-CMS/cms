<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

final class ShellTheme extends ShellBlock
{
    private const MODES = ['system', 'light', 'dark'];

    protected static function name(): string
    {
        return 'theme';
    }

    protected static function icon(): string
    {
        return 'tb.outline.circle-half-2';
    }

    protected static function settings(): array
    {
        return [
            Field::select('placement')
                ->options(self::placements(['bottom-start', 'bottom-end', 'top-start', 'top-end']))
                ->default('bottom-start')
                ->label('studio-shell.fields.placement'),
        ];
    }

    /** default = dropdown menu, segmented = the sidebar's three buttons */
    public static function variants(): array
    {
        return ['default', 'segmented'];
    }

    public static function shown(array $settings, string $variant): bool
    {
        return (bool) config('app.change_theme');
    }

    /** Theme switch links are full page loads: not boosted. */
    public static function boost(): bool
    {
        return false;
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-theme-set'], optional: [
            'id',
            'data-theme-pref',
            'data-theme-label',
            'data-dropdown-open',
            'data-dropdown',
            'data-dropdown-placement',
            'data-tooltip',
            'data-tooltip-placement',
        ]);
    }

    /** Icon visibility in the trigger is set by ui-state-theme.js from data-theme-pref (a template has no inline style). */
    public static function model(array $settings, array $data): array
    {
        $pref = cookie()->has('theme') ? (string) cookie()->get('theme') : 'system';
        $pref = in_array($pref, self::MODES, true) ? $pref : 'system';
        $labels = [
            'system' => __('profile.edit.main.profile_theme.fields.system.label'),
            'light' => __('profile.edit.main.profile_theme.fields.light.label'),
            'dark' => __('profile.edit.main.profile_theme.fields.dark.label'),
        ];
        $icons = ['system' => 'sl.linear.monitor', 'light' => 'sl.linear.sun', 'dark' => 'sl.linear.moon'];
        $row = static fn(string $mode): array => [
            'mode' => $mode,
            'label' => $labels[$mode],
            'icon' => $icons[$mode],
            'active_class' => $pref === $mode ? 'active' : '',
            'current' => $pref === $mode ? 'true' : 'false',
        ];

        return [
            'pref' => $pref,
            'label' => $labels[$pref],
            'change_label' => __('def.change_theme'),
            'placement' => (string) ( $settings['placement'] ?? 'bottom-start' ),
            'options' => array_map($row, self::MODES),
            'menu_options' => array_map($row, ['system', 'dark', 'light']),
        ];
    }
}
