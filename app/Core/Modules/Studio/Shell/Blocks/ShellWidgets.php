<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\GlobalSearch\Providers\GlobalSearchServiceProvider;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Studio\Shell\ShellBlock;
use Flute\Core\Template\HeaderItems;
use Flute\Core\Template\Values\HeaderElement;

/** Where modules' header widgets land: the `HeaderItem` elements and the `navbar-logo` / `navbar-actions` stacks. */
final class ShellWidgets extends ShellBlock
{
    public const SLOTS = ['logo', 'logo-bare', 'actions'];

    protected static function name(): string
    {
        return 'widgets';
    }

    protected static function icon(): string
    {
        return 'tb.outline.puzzle';
    }

    protected static function region(): string
    {
        return 'end';
    }

    protected static function settings(): array
    {
        $slots = [];

        foreach (self::SLOTS as $slot) {
            $slots[$slot] = 'studio-shell.slots.' . $slot;
        }

        return [Field::select('slot')->options($slots)->default('actions')->label('studio-shell.fields.slot')];
    }

    /** A guest or a bare logo slot with no module widget prints nothing: drop the node. */
    public static function shown(array $settings, string $variant): bool
    {
        return trim(self::content($settings)) !== '';
    }

    /** @return list<HeaderElement> */
    public static function items(): array
    {
        return app(HeaderItems::class)->for(user()->getCurrentUser());
    }

    public static function about(string $slot = ''): ?array
    {
        if ($slot !== '' && $slot !== 'actions') {
            return null;
        }
        $names = [];
        $links = [];

        foreach (self::items() as $item) {
            $name = $item->label !== null ? __($item->label) : '';
            $names[] = $name;
            if ($item->settings !== null && $name !== '') {
                $links[] = [
                    'url' => (string) url($item->settings),
                    'label' => __('studio-shell.about.edit_widget', ['name' => $name]),
                ];
            }
        }
        // The core's search trigger rides the same `navbar-actions` stack as the modules' markup.
        if (GlobalSearchServiceProvider::available()) {
            $names[] = __('studio-shell.about.search');
        }
        $named = array_values(array_filter($names, static fn(string $name): bool => $name !== ''));
        $unnamed = count($names) - count($named);
        $gone = $unnamed > 0 ? [...$named, __('studio-shell.about.widgets_others', ['count' => $unnamed])] : $named;
        if ($unnamed > 0) {
            $named[] = __('studio-shell.about.widgets_more', ['count' => $unnamed]);
        }

        // These render only inside this block: deleting it takes them out of the header too.
        $list = implode(', ', $gone);

        return [
            'note' => __($names === [] ? 'studio-shell.about.widgets_none' : 'studio-shell.about.widgets'),
            'lines' => $named,
            'links' => $links,
            'warn' => $names === [] ? '' : __('studio-shell.about.widgets_go', ['names' => $list]),
            'removed' => $names === [] ? '' : __('studio-shell.about.widgets_gone', ['names' => $list]),
        ];
    }

    /** The modules' markup itself: a template only decides where it sits. */
    public static function parts(array $settings, array $data, array $children): array
    {
        return ['content' => self::content($settings)];
    }

    private static function content(array $settings): string
    {
        return (string) view(static::view(), [
            'settings' => $settings,
            'data' => [],
            'variant' => 'default',
            'children' => [],
        ])->render();
    }
}
