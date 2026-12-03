<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Emoji;

/** An emoji as a reaction key and back: `u` + its code points in hex, joined by `_` (`u1f602`, `u2764_fe0f`). */
final class EmojiKeys
{
    public const SUGGESTED = [
        '👍',
        '👎',
        '❤️',
        '🔥',
        '😂',
        '😮',
        '😢',
        '😡',
        '🎉',
        '👏',
        '🙏',
        '💯',
        '👀',
        '🤔',
        '💀',
        '🤡',
        '🚀',
        '✅',
    ];

    /** One emoji: a pictograph or a flag, with its modifiers and joiners. */
    private const PATTERN = '/\A(?:\p{Extended_Pictographic}|[\x{1F1E6}-\x{1F1FF}])[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}\x{1F3FB}-\x{1F3FF}\x{FE0F}\x{200D}]*\z/u';

    /** The key an emoji is stored under (`u1f602`, `u2764_fe0f`), or null when the text is not one emoji. */
    public static function key(string $emoji): ?string
    {
        $emoji = trim($emoji);
        if (preg_match(self::PATTERN, $emoji) !== 1) {
            return null;
        }

        $key =
            'u'
            . implode('_', array_map(static fn(string $char): string => dechex(mb_ord($char)), mb_str_split($emoji)));

        return preg_match('/\A[a-z0-9_]{1,32}\z/', $key) === 1 ? $key : null;
    }

    public static function emojiOf(string $key): ?string
    {
        if (preg_match('/\Au[0-9a-f]{2,6}(?:_[0-9a-f]{2,6})*\z/', $key) !== 1) {
            return null;
        }

        $emoji = '';
        foreach (explode('_', substr($key, 1)) as $hex) {
            $char = mb_chr((int) hexdec($hex));
            if ($char === false) {
                return null;
            }
            $emoji .= $char;
        }

        return preg_match(self::PATTERN, $emoji) === 1 ? $emoji : null;
    }
}
