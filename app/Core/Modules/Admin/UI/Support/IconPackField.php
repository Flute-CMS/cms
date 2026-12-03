<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Closure;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPack;
use InvalidArgumentException;

/**
 * Pack picker for a registered {@see IconPacks} kind: lists each pack's icons and, with the kind's permission, upload and deletion.
 * `$lang` keys: count (plural), builtin, files_only, broken, missing, delete, delete_confirm, in_use (plural), empty, dropzone, hint, button, success.
 */
final class IconPackField
{
    /**
     * @param string $id fragment id: the block is reloaded by it after an upload or a deletion,
     *                   with the pack to select in the `$name` query parameter
     * @param string $uploadUrl POST `archive` → `{success, message, pack}`
     * @param string $deleteUrl POST `pack` → `{success, message}`
     * @param (Closure(IconPack): array{count: string, items: list<array<string, mixed>>})|null $describe
     *        the kind's own wording of a pack; an item is `key`, `title`, `url`, plus optional
     *        `note` (a line under the title) and, for an icon without an image, `label` and `color`
     */
    public static function make(
        string $kind,
        string $name,
        string $id,
        string $label,
        string $value,
        string $lang,
        string $uploadUrl,
        string $deleteUrl,
        ?string $help = null,
        ?Closure $describe = null,
    ): Component {
        $packs = app(IconPacks::class);
        $definition = $packs->kind($kind) ?? throw new InvalidArgumentException('Unknown icon pack kind: ' . $kind);
        $canManage = (bool) user()->can($definition->permission);
        $block = compact('id', 'name', 'lang', 'uploadUrl', 'deleteUrl');
        $options = [];
        $meta = [];
        $ribbons = [];

        $all = $packs->all($definition);
        usort(
            $all,
            static fn(IconPack $a, IconPack $b): int => (
                [!$a->isBuiltin(), mb_strtolower($a->name())] <=> [
                    !$b->isBuiltin(),
                    mb_strtolower($b->name()),
                ]
            ),
        );

        foreach ($all as $pack) {
            $view = ( $describe ?? self::describe($lang) )($pack)
            + [
                'pack' => $pack->pack,
                'name' => $pack->name(),
                'builtin' => $pack->isBuiltin(),
                'filesOnly' => $pack->manifest === null,
                'meta' => array_values(array_filter([
                    $pack->manifest['author'] ?? null,
                    isset($pack->manifest['v']) ? 'v' . $pack->manifest['v'] : null,
                ])),
                'used' => $canManage && !$pack->isBuiltin() ? $packs->usage($definition, $pack->pack) : 0,
            ];
            $options[$pack->pack] = $view['name'];
            $meta[$pack->pack] = [
                'optionHtml' => view('admin::ui.iconpack.option', ['pack' => $view, 'count' => true])->render(),
                'itemHtml' => view('admin::ui.iconpack.option', ['pack' => $view, 'count' => false])->render(),
            ];
            $ribbons[] = Component::make('when', $id . '-' . $pack->pack)
                ->props(['field' => $name, 'value' => $pack->pack])
                ->children([
                    Component::make('raw')->props([
                        'html' => view('admin::ui.iconpack.ribbon', [
                            'pack' => $view,
                            'block' => $block,
                            'canManage' => $canManage,
                        ])->render(),
                    ]),
                ]);
        }

        $children = [];

        if ($options !== []) {
            if (!isset($options[$value])) {
                $children[] = Component::make('alert')->props([
                    'variant' => 'warning',
                    'text' => __($lang . '.missing', ['name' => $value]),
                ]);
            }

            $children[] = Select::make($name, $label)
                ->options($options)
                ->optionsMeta($meta)
                ->prop('allowEmpty', false)
                ->prop('help', $help)
                ->value($value);
        }

        if ($canManage) {
            $ribbons[] = Component::make('raw')->props([
                'html' => view('admin::ui.iconpack.upload', ['block' => $block, 'none' => $options === []])->render(),
            ]);
        } elseif ($options === []) {
            $ribbons[] = Component::make('raw')->props(['text' => __($lang . '.empty')]);
        }

        return Component::make('stack', $id)->props(['gap' => 'sm'])->children([...$children, ...$ribbons]);
    }

    /** @return Closure(IconPack): array{count: string, items: list<array<string, mixed>>} */
    private static function describe(string $lang): Closure
    {
        return static fn(IconPack $pack): array => [
            'count' => trans_choice($lang . '.count', count($pack->keys())),
            'items' => $pack->all(),
        ];
    }
}
