<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Emoji;

/** The look of emoji in reactions and comments: the visitor's system font or one of the image sets shipped in `assets/emoji/`. */
enum EmojiStyle: string
{
    case Fluent = 'fluent';
    case Noto = 'noto';
    case Twemoji = 'twemoji';
    case System = 'system';

    public const DEFAULT = self::Fluent;

    public static function current(): self
    {
        return self::tryFrom((string) config('discussion.emoji.set', self::DEFAULT->value)) ?? self::DEFAULT;
    }

    /** @return ?string the file extension of the set, null for the system font */
    public function extension(): ?string
    {
        return match ($this) {
            self::System => null,
            self::Twemoji => 'svg',
            default => 'webp',
        };
    }

    public function animates(): bool
    {
        return $this === self::Noto;
    }

    /** Author and licence, shown next to the choice: the image licences ask for attribution. */
    public function credit(): string
    {
        return match ($this) {
            self::Fluent => 'Fluent Emoji © Microsoft, MIT',
            self::Noto => 'Noto Emoji © Google, Apache 2.0; animated Noto Emoji, CC BY 4.0',
            self::Twemoji => 'Twemoji © Twitter and contributors, CC BY 4.0',
            self::System => '',
        };
    }
}
