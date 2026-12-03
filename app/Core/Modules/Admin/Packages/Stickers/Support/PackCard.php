<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Support;

use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerPacks;

/**
 * One pack as a card: who may use it, the switch, the grid of its stickers. Its name and roles change in the pack
 * window, so the list holds no form and reloads safely.
 */
final class PackCard
{
    private const T = 'admin-stickers.';

    public static function id(int $packId): string
    {
        return 'sticker-pack-' . $packId;
    }

    public static function metaId(int $packId): string
    {
        return 'sticker-meta-' . $packId;
    }

    public static function gridId(int $packId): string
    {
        return 'sticker-grid-' . $packId;
    }

    /**
     * @param list<Sticker> $stickers
     * @param array<int, string> $roleNames role id => name
     */
    public static function make(
        StickerPack $pack,
        array $stickers,
        array $roleNames,
        bool $first,
        bool $last,
    ): Component {
        return Component::make('card', self::id($pack->id))
            ->props([
                'title' => $pack->title,
                'badge' => str_starts_with((string) $pack->source, 'telegram:') ? self::T . 'pack.telegram' : null,
                'menu' => self::menu($pack, count($stickers), $first, $last),
            ])
            ->children([self::meta($pack, count($stickers), $roleNames), self::grid($pack, $stickers)]);
    }

    /** @param array<int, string> $roleNames */
    public static function meta(StickerPack $pack, int $count, array $roleNames): Component
    {
        $roles = array_values(array_filter(array_map(
            static fn(int $id): ?string => $roleNames[$id] ?? null,
            array_map(intval(...), (array) ( $pack->roles ?? [] )),
        )));

        return Component::make('raw', self::metaId($pack->id))->props([
            'html' => view('admin-stickers::meta', [
                'id' => self::metaId($pack->id),
                'pack' => $pack,
                'count' => $count,
                'roles' => $roles,
            ])->render(),
        ]);
    }

    /** @param list<Sticker> $stickers */
    public static function grid(StickerPack $pack, array $stickers): Component
    {
        return Component::make('raw', self::gridId($pack->id))->props([
            'html' => view('admin-stickers::grid', [
                'id' => self::gridId($pack->id),
                'pack' => $pack,
                'stickers' => $stickers,
                'full' => count($stickers) >= StickerPacks::MAX_PER_PACK,
            ])->render(),
        ]);
    }

    /** @return array<int, string> */
    public static function roleNames(): array
    {
        $names = [];
        foreach (Role::query()->fetchAll() as $role) {
            $names[$role->id] = (string) $role->name;
        }

        return $names;
    }

    /** @return list<array<string, mixed>> */
    private static function menu(StickerPack $pack, int $count, bool $first, bool $last): array
    {
        $items = [[
            'label' => self::T . 'pack.edit',
            'icon' => 'sl.linear.pen-2',
            'action' => 'openStickerPack',
            'rowId' => $pack->id,
        ]];
        if (!$first) {
            $items[] = self::move($pack, -1, 'pack.up', 'sl.linear.alt-arrow-up');
        }
        if (!$last) {
            $items[] = self::move($pack, 1, 'pack.down', 'sl.linear.alt-arrow-down');
        }
        $items[] = [
            'label' => self::T . 'pack.delete',
            'icon' => 'sl.linear.trash-bin-minimalistic',
            'action' => 'deletePack',
            'rowId' => $pack->id,
            'confirm' => __(self::T . 'pack.delete_confirm', [
                ':title' => $pack->title,
                ':stickers' => trans_choice(self::T . 'pack.stickers', $count),
            ]),
            'confirmOk' => self::T . 'pack.delete',
            'danger' => true,
        ];

        return $items;
    }

    /** @return array<string, mixed> */
    private static function move(StickerPack $pack, int $by, string $label, string $icon): array
    {
        return [
            'label' => self::T . $label,
            'icon' => $icon,
            'action' => 'movePack',
            'rowId' => $pack->id,
            'params' => ['by' => $by],
        ];
    }
}
