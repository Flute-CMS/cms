<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Wire;

use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Emoji\EmojiCatalog;
use Flute\Core\Discussion\Emoji\EmojiImages;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerMarkup;

/**
 * The tabs of the emoji and sticker picker: for a reaction on a type of object, or for the text of a comment.
 * One fragment per page and mode: `kit/reactions.js` keeps it and reuses it for every row.
 */
final class EmojiPicker
{
    public const FRAGMENT = 'picker';

    public const REACT = 'react';
    public const INSERT = 'insert';

    public function __construct(
        private readonly Reactions $reactions,
        private readonly StickerCatalog $stickers,
        private readonly EmojiImages $emoji,
    ) {
    }

    public static function address(string $mode, string $type = ''): string
    {
        return (
            url(route('wire.fragment'))
            . '?'
            . http_build_query([
                '_surface' => DiscussionSurface::ID,
                '_fragment' => self::FRAGMENT,
                'mode' => $mode,
                'type' => $type,
            ])
        );
    }

    /** @return ?array{mode: string, groups: list<array<string, mixed>>, packs: list<array<string, mixed>>} */
    public function of(string $mode, string $type, ?User $viewer): ?array
    {
        if ($viewer === null || $mode !== self::REACT && $mode !== self::INSERT) {
            return null;
        }
        $open = $mode === self::REACT && $this->reactions->open($type);
        $emoji = $mode === self::REACT ? $open : (bool) config('discussion.editor.emoji', true);
        $stickers = $mode === self::REACT
            ? $open && config('discussion.reactions.stickers', true)
            : (bool) config('discussion.editor.stickers', true);
        $picker = [
            'mode' => $mode,
            'groups' => $emoji ? $this->groups() : [],
            'packs' => $stickers ? $this->packs($viewer) : [],
        ];

        return $picker['groups'] === [] && $picker['packs'] === [] ? null : $picker;
    }

    /** @return list<array<string, mixed>> */
    private function groups(): array
    {
        $names = EmojiCatalog::names((string) app()->getLang());
        $groups = [];
        foreach (EmojiCatalog::all() as $row) {
            $key = Reactions::emojiKey($row['e']);
            if ($key === null) {
                continue;
            }
            [$label, $tags] = explode('|', ( $names[$row['k']] ?? '' ) . '|');
            $groups[$row['g']][] = [
                'key' => $key,
                'text' => $row['e'],
                'label' => $label !== '' ? $label : $row['e'],
                'search' => mb_strtolower(trim($label . ' ' . $tags)),
                'html' => $this->emoji->html($row['e'], 'emoji-picker__glyph'),
            ];
        }

        return array_values(array_map(static fn(string $group): array => [
            'id' => $group,
            'label' => __('discussion.picker.groups.' . $group),
            'items' => $groups[$group],
        ], array_values(array_filter(EmojiCatalog::GROUPS, static fn(string $group): bool => isset($groups[$group])))));
    }

    /** @return list<array<string, mixed>> */
    private function packs(User $viewer): array
    {
        $usable = $this->stickers->usablePacks($viewer);
        $grouped = $this->stickers->grouped(array_map(static fn($pack): int => $pack->id, $usable));
        $packs = [];
        foreach ($usable as $pack) {
            $stickers = $grouped[$pack->id] ?? [];
            $items = array_map(static fn($sticker): array => [
                'key' => StickerCatalog::keyOf($sticker->id),
                'text' => StickerCatalog::token($sticker->id),
                'label' => $sticker->emoji !== '' ? $sticker->emoji : __('discussion.sticker.alt'),
                'search' => $sticker->emoji,
                'html' => StickerMarkup::html($sticker, 'emoji-picker__sticker'),
            ], $stickers);
            if ($items !== []) {
                $packs[] = [
                    'id' => $pack->id,
                    'title' => $pack->title,
                    'cover' => StickerMarkup::still($stickers[0], 'emoji-picker__cover'),
                    'items' => $items,
                ];
            }
        }

        return $packs;
    }
}
