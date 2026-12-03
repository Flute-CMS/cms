<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

/**
 * Animated GIF and WebP kept undecoded (GD reads only their first frame): a structure walk that drops everything
 * but the frames, and the first frame as a still picture.
 */
final class AnimatedImages
{
    private const GIF_LOOPS = ['NETSCAPE2.0', 'ANIMEXTS1.0'];

    /** @return ?array{bytes: string, frames: int} null when the bytes are not a well-formed GIF */
    public static function cleanGif(string $bytes): ?array
    {
        $length = strlen($bytes);
        $head = substr($bytes, 0, 6);
        if ($length < 14 || $head !== 'GIF87a' && $head !== 'GIF89a') {
            return null;
        }
        $at = 13 + self::colorTable(ord($bytes[10]));
        $out = substr($bytes, 0, $at);
        $frames = 0;
        while ($at < $length) {
            $block = $bytes[$at];
            if ($block === "\x3B") {
                return $frames === 0 ? null : ['bytes' => $out . "\x3B", 'frames' => $frames];
            }
            if ($block === "\x2C") {
                if (( $at + 11 ) > $length) {
                    return null;
                }
                $start = $at;
                $at += 10 + self::colorTable(ord($bytes[$at + 9])) + 1;
                $end = self::subBlocks($bytes, $at);
                if ($end === null) {
                    return null;
                }
                $out .= substr($bytes, $start, $end - $start);
                $at = $end;
                $frames++;

                continue;
            }
            if ($block !== "\x21" || ( $at + 2 ) > $length) {
                return null;
            }
            $label = ord($bytes[$at + 1]);
            $end = self::subBlocks($bytes, $at + 2);
            if ($end === null) {
                return null;
            }
            $keep = $label === 0xF9 || $label === 0xFF && in_array(substr($bytes, $at + 3, 11), self::GIF_LOOPS, true);
            if ($keep) {
                $out .= substr($bytes, $at, $end - $at);
            }
            $at = $end;
        }

        return null;
    }

    public static function isAnimatedWebp(string $bytes): bool
    {
        return (
            strlen($bytes) > 21
            && substr($bytes, 0, 4) === 'RIFF'
            && substr($bytes, 8, 8) === 'WEBPVP8X'
            && ( ord($bytes[20]) & 0x02 ) !== 0
        );
    }

    /** @return ?string the first frame of an animated WebP as a WebP of its own, null when it cannot be cut out */
    public static function firstWebpFrame(string $bytes): ?string
    {
        $length = strlen($bytes);
        $at = 12;
        while (( $at + 8 ) <= $length) {
            $type = substr($bytes, $at, 4);
            $size = (int) ( unpack('V', $bytes, $at + 4)[1] ?? 0 );
            if ($type === 'ANMF' && $size > 16) {
                $width = self::uint24($bytes, $at + 14) + 1;
                $height = self::uint24($bytes, $at + 17) + 1;
                $frame = substr($bytes, $at + 24, $size - 16);
                $alpha = str_contains(substr($frame, 0, 4), 'ALPH') || str_starts_with($frame, 'VP8L');
                $vp8x =
                    'VP8X'
                    . pack('V', 10)
                    . chr($alpha ? 0x10 : 0)
                    . "\0\0\0"
                    . substr(pack('V', $width - 1), 0, 3)
                    . substr(pack('V', $height - 1), 0, 3);
                $body = 'WEBP' . $vp8x . $frame;

                return 'RIFF' . pack('V', strlen($body)) . $body;
            }
            $at += 8 + $size + ( $size & 1 );
        }

        return null;
    }

    private static function colorTable(int $packed): int
    {
        return ( $packed & 0x80 ) === 0 ? 0 : 3 * ( 2 ** ( ( $packed & 0x07 ) + 1 ) );
    }

    /** @return ?int the offset after the terminating empty sub-block */
    private static function subBlocks(string $bytes, int $at): ?int
    {
        $length = strlen($bytes);
        while ($at < $length) {
            $size = ord($bytes[$at]);
            $at += 1 + $size;
            if ($size === 0) {
                return $at <= $length ? $at : null;
            }
        }

        return null;
    }

    private static function uint24(string $bytes, int $at): int
    {
        return (int) ( unpack('V', substr($bytes, $at, 3) . "\0")[1] ?? 0 );
    }
}
