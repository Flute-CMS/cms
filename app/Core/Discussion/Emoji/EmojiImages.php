<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Emoji;

/**
 * Draws an emoji with the site's set: an `<img>` of the set's file, the glyph itself for the system font or an
 * emoji no set draws. Animated files (Noto) ride in `data-emoji-motion`; `kit/emoji.js` plays them by the
 * `discussion.emoji.animation` mode, never under reduced motion.
 */
final class EmojiImages
{
    /** One emoji: a keycap, a flag, or a pictograph shown as emoji with its skin tone and ZWJ joins. */
    public const SEQUENCE = '/(?:[#*0-9]\x{FE0F}?\x{20E3}|[\x{1F1E6}-\x{1F1FF}]{2}|(?:\p{Emoji_Presentation}\x{FE0F}?|\p{Extended_Pictographic}\x{FE0F})[\x{1F3FB}-\x{1F3FF}]?(?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?[\x{1F3FB}-\x{1F3FF}]?)*)/u';

    public const ANIMATION_HOVER = 'hover';
    public const ANIMATION_ONCE = 'once';
    public const ANIMATION_OFF = 'off';

    /** @var array<string, ?array{0: string, 1: string}> */
    private array $bases = [];

    /** @var ?array<string, true> */
    private ?array $animated = null;

    public function style(): EmojiStyle
    {
        return EmojiStyle::current();
    }

    public function animation(): string
    {
        $mode = (string) config('discussion.emoji.animation', self::ANIMATION_HOVER);

        return in_array($mode, [self::ANIMATION_HOVER, self::ANIMATION_ONCE], true) && $this->style()->animates()
            ? $mode
            : self::ANIMATION_OFF;
    }

    /** @return ?string the picture of the emoji in the set, null when the set (or the system font) has none */
    public function src(string $emoji, ?EmojiStyle $style = null): ?string
    {
        $style ??= $this->style();
        $extension = $style->extension();
        $base = $extension === null ? null : $this->base($style->value);
        if ($base === null || !EmojiCatalog::has($emoji)) {
            return null;
        }

        return $base[0] . EmojiCatalog::fileKey($emoji) . '.' . $extension . $base[1];
    }

    public function motion(string $emoji): ?string
    {
        if ($this->animation() === self::ANIMATION_OFF || !$this->style()->animates()) {
            return null;
        }
        $key = EmojiCatalog::fileKey($emoji);
        $base = $this->base(EmojiStyle::Noto->value . '/anim');
        if ($base === null || !isset($this->animatedKeys()[$key])) {
            return null;
        }

        return $base[0] . $key . '.webp' . $base[1];
    }

    /** The emoji as markup: the set's picture, or the escaped glyph. */
    public function html(string $emoji, string $class = 'emoji'): string
    {
        $src = $this->src($emoji);
        if ($src === null) {
            return htmlspecialchars($emoji, ENT_QUOTES);
        }
        $motion = $this->motion($emoji);

        return sprintf(
            '<img class="%s" src="%s" alt="%s" draggable="false" loading="lazy" decoding="async" width="72" height="72"%s>',
            htmlspecialchars($class, ENT_QUOTES),
            htmlspecialchars($src, ENT_QUOTES),
            htmlspecialchars($emoji, ENT_QUOTES),
            $motion === null
                ? ''
                : ' data-emoji-motion="'
                . htmlspecialchars($motion, ENT_QUOTES)
                . '" data-emoji-play="'
                . $this->animation()
                . '"',
        );
    }

    /** Every emoji in the text of sanitized HTML drawn with the set. */
    public function inline(string $html): string
    {
        if ($this->style() === EmojiStyle::System || preg_match(self::SEQUENCE, $html) !== 1) {
            return $html;
        }

        return self::eachText(
            $html,
            fn(string $text): string => (string) preg_replace_callback(
                self::SEQUENCE,
                fn(array $m): string => $this->src($m[0]) === null ? $m[0] : $this->html($m[0]),
                $text,
            ),
        );
    }

    /**
     * Maps the text between the tags of sanitized HTML; code and preformatted text stay as typed.
     *
     * @param callable(string): string $map
     */
    public static function eachText(string $html, callable $map): string
    {
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $code = 0;
        foreach ($parts as $i => $part) {
            if ($part !== '' && $part[0] === '<') {
                if (preg_match('#\A<(/?)(code|pre)\b#i', $part, $m) === 1) {
                    $code = max(0, $code + ( $m[1] === '/' ? -1 : 1 ));
                }

                continue;
            }
            if ($code === 0 && $part !== '') {
                $parts[$i] = $map($part);
            }
        }

        return implode('', $parts);
    }

    /** A text of nothing but up to `$max` emoji (spaces aside) is shown large. */
    public static function onlyEmoji(string $text, int $max = 3): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }
        $count = preg_match_all(self::SEQUENCE, $text);
        $rest = trim((string) preg_replace(self::SEQUENCE, '', $text));

        return $count > 0 && $count <= $max && $rest === '';
    }

    /**
     * Base URL of a set folder with its cache buster: one `stat` per set, not one per picture.
     *
     * @return ?array{0: string, 1: string}
     */
    private function base(string $folder): ?array
    {
        if (!array_key_exists($folder, $this->bases)) {
            $dir = BASE_PATH . 'public/assets/emoji/' . $folder;
            $mtime = @filemtime($dir);
            $this->bases[$folder] = $mtime === false
                ? null
                : [rtrim(url('assets/emoji/' . $folder)->get(), '/') . '/', '?v=' . $mtime];
        }

        return $this->bases[$folder];
    }

    /** @return array<string, true> */
    private function animatedKeys(): array
    {
        if ($this->animated === null) {
            $this->animated = [];
            foreach (glob(BASE_PATH . 'public/assets/emoji/noto/anim/*.webp') ?: [] as $file) {
                $this->animated[basename($file, '.webp')] = true;
            }
        }

        return $this->animated;
    }
}
