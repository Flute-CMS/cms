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
 * What the reactions row of one object shows: the quick keys, then every other key someone set, with numbers;
 * the viewer's own marked. Glyphs come drawn with the site's emoji set and stickers.
 */
final class ReactionStrip
{
    public function __construct(
        private readonly Reactions $reactions,
        private readonly EmojiImages $emoji,
        private readonly StickerCatalog $stickers,
    ) {
    }

    public static function domId(string $type, string $subjectId): string
    {
        return 'reactions-' . substr(md5($type . ':' . $subjectId), 0, 12);
    }

    /** @return ?array<string, mixed> null when the type takes no reactions or the viewer may not see the object */
    public function of(string $type, string $subjectId, ?User $viewer): ?array
    {
        if ($this->reactions->keys($type) === [] || !$this->reactions->visible($viewer, $type, $subjectId)) {
            return null;
        }

        return $this->row(
            $type,
            $subjectId,
            $this->reactions->counts($type, [$subjectId])[$subjectId] ?? [],
            $viewer === null ? [] : $this->reactions->mine($viewer, $type, [$subjectId])[$subjectId] ?? [],
            $this->reactions->canReact($viewer, $type, $subjectId),
        );
    }

    /**
     * The same from numbers a list already read in one batch.
     *
     * @param array<string, int> $counts
     * @param list<string> $mine
     * @return array<string, mixed>
     */
    public function row(string $type, string $subjectId, array $counts, array $mine, bool $can): array
    {
        $quick = $this->reactions->keys($type);
        arsort($counts);
        $rest = array_values(array_diff(array_keys(array_filter($counts)), $quick));
        $stickers = $this->stickers->many(array_values(array_filter(array_map(
            static fn(string $key): ?int => StickerCatalog::idOfKey($key),
            [...$quick, ...$rest],
        ))));

        $keys = [];
        foreach ([...$quick, ...$rest] as $key) {
            $glyph = $this->glyph((string) $key, $stickers, in_array($key, $quick, true));
            if ($glyph === null) {
                continue;
            }
            $keys[] = $glyph
            + [
                'key' => (string) $key,
                'count' => $counts[$key] ?? 0,
                'mine' => in_array($key, $mine, true),
                'quick' => in_array($key, $quick, true),
            ];
        }

        return [
            'id' => self::domId($type, $subjectId),
            'type' => $type,
            'subject' => $subjectId,
            'keys' => $keys,
            'can' => $can,
            'open' => $can && $this->reactions->open($type),
            'poll' => $this->reactions->isPoll($type),
        ];
    }

    /**
     * @param array<int, \Flute\Core\Database\Entities\Sticker> $stickers
     * @return ?array{label: string, html: ?string, icon?: string, sticker: bool} null = not drawn: a sticker that is
     *     gone, or a key outside the set that is neither an emoji of the catalogue nor a key with a look of its own
     */
    private function glyph(string $key, array $stickers, bool $quick): ?array
    {
        $look = $this->reactions->look($key);
        $stray = !$quick && $look['sticker'] === null && !$this->reactions->describes($key);
        if ($stray && ( $look['emoji'] === null || !EmojiCatalog::has($look['emoji']) )) {
            return null;
        }
        if ($look['sticker'] !== null) {
            $sticker = $stickers[$look['sticker']] ?? null;

            return (
                $sticker === null
                    ? null
                    : [
                        'label' => $sticker->emoji !== '' ? $sticker->emoji : (string) __('discussion.sticker.alt'),
                        'html' => StickerMarkup::html($sticker, 'reactions__sticker'),
                        'sticker' => true,
                    ]
            );
        }
        if ($look['emoji'] !== null) {
            return [
                'label' => $look['label'],
                'html' => $this->emoji->html($look['emoji'], 'reactions__emoji'),
                'sticker' => false,
            ];
        }

        return [
            'label' => $look['label'],
            'html' => null,
            'icon' => $look['icon'],
            'sticker' => false,
        ];
    }
}
