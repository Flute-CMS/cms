<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Stickers;

use Flute\Core\Database\Entities\Sticker;

/**
 * A sticker as markup. Anything that moves is still without a script and under reduced motion: an animated picture
 * falls back to its first frame through `<picture>`, a video and a Lottie show the first frame until
 * `kit/reactions.js` plays them on screen.
 */
final class StickerMarkup
{
    public static function html(Sticker $sticker, string $class = 'sticker'): string
    {
        $alt = htmlspecialchars(
            $sticker->emoji !== '' ? $sticker->emoji : (string) __('discussion.sticker.alt'),
            ENT_QUOTES,
        );
        $class = htmlspecialchars($class, ENT_QUOTES);
        $src = htmlspecialchars(self::url($sticker->file), ENT_QUOTES);
        $still = $sticker->still === null ? '' : htmlspecialchars(self::url($sticker->still), ENT_QUOTES);

        return match ($sticker->kind) {
            Sticker::VIDEO => sprintf(
                '<video class="%s" src="%s" poster="%s" muted loop playsinline preload="none" aria-label="%s" data-sticker-video></video>',
                $class,
                $src,
                $still,
                $alt,
            ),
            Sticker::LOTTIE => sprintf(
                '<span class="%s" role="img" aria-label="%s" data-sticker-lottie="%s">%s</span>',
                $class,
                $alt,
                $src,
                $still === '' ? '' : '<img src="' . $still . '" alt="" loading="lazy" decoding="async">',
            ),
            Sticker::ANIMATED => $still === ''
                ? self::img($class, $src, $alt)
                : sprintf(
                    '<picture class="%s"><source media="(prefers-reduced-motion: reduce)" srcset="%s">%s</picture>',
                    $class,
                    $still,
                    self::img('', $src, $alt),
                ),
            default => self::img($class, $src, $alt),
        };
    }

    /** The first frame (or the picture itself) for a small, decorative place such as a pack's tab. */
    public static function still(Sticker $sticker, string $class): string
    {
        if ($sticker->still === null && in_array($sticker->kind, [Sticker::LOTTIE, Sticker::VIDEO], true)) {
            return self::html($sticker, $class);
        }

        return self::img(
            htmlspecialchars($class, ENT_QUOTES),
            htmlspecialchars(self::url($sticker->still ?? $sticker->file), ENT_QUOTES),
            '',
        );
    }

    private static function img(string $class, string $src, string $alt): string
    {
        return sprintf(
            '<img%s src="%s" alt="%s" loading="lazy" decoding="async" draggable="false">',
            $class === '' ? '' : ' class="' . $class . '"',
            $src,
            $alt,
        );
    }

    private static function url(string $path): string
    {
        return (string) url($path)->get();
    }
}
