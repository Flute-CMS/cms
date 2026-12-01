<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

use DateTimeImmutable;
use Flute\Core\Surfaces\Values\FragmentTarget;

/**
 * Something attached to a queue item to decide on; the core draws each kind, the module supplies data only.
 */
final class Evidence
{
    public const LINK = 'link';
    public const IMAGE = 'image';
    public const QUOTE = 'quote';
    public const PLAYERS = 'players';
    public const FRAGMENT = 'fragment';

    private const MAX_PLAYERS = 20;

    /** @param list<int> $playerIds */
    private function __construct(
        public readonly string $kind,
        public readonly string $label = '',
        public readonly ?string $url = null,
        public readonly ?string $hint = null,
        public readonly ?string $author = null,
        public readonly ?DateTimeImmutable $at = null,
        public readonly array $playerIds = [],
        public readonly ?FragmentTarget $fragment = null,
        public readonly ?int $playerId = null,
        public readonly bool $markdown = false,
    ) {
    }

    /** Opens in a new tab. An address that is not http(s) or site-relative is dropped with the link. */
    public static function link(string $label, string $url, ?string $hint = null): self
    {
        return new self(self::LINK, $label, self::safeUrl($url), $hint);
    }

    /** A preview that opens full size. */
    public static function image(string $url, ?string $caption = null): self
    {
        return new self(self::IMAGE, (string) $caption, self::safeUrl($url));
    }

    /**
     * A chat line or a message; consecutive quotes read as one feed.
     * `$playerId` = the author as a player: the line gets that player's face.
     * `$markdown` = the text is Markdown, rendered in safe mode; otherwise it is shown as typed.
     */
    public static function quote(
        string $text,
        ?string $author = null,
        ?DateTimeImmutable $at = null,
        ?int $playerId = null,
        bool $markdown = false,
    ): self {
        return new self(self::QUOTE, $text, author: $author, at: $at, playerId: $playerId, markdown: $markdown);
    }

    /**
     * Players related to the item; each opens in the panel. The core resolves them in one query.
     *
     * @param list<int> $playerIds
     */
    public static function players(string $label, array $playerIds, ?string $hint = null): self
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $playerIds),
            static fn(int $id): bool => $id > 0,
        )));

        return new self(self::PLAYERS, $label, hint: $hint, playerIds: array_slice($ids, 0, self::MAX_PLAYERS));
    }

    /** A module's own wire fragment (a demo player, a diff), loaded when the block is opened. */
    public static function fragment(FragmentTarget $target, string $label): self
    {
        return new self(self::FRAGMENT, $label, fragment: $target);
    }

    /** Whether there is anything to draw: a link or an image whose address was dropped is not. */
    public function usable(): bool
    {
        return match ($this->kind) {
            self::LINK, self::IMAGE => $this->url !== null,
            self::PLAYERS => $this->playerIds !== [],
            self::QUOTE => $this->label !== '',
            default => true,
        };
    }

    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);
        $local = str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\');

        return $local || preg_match('#\Ahttps?://[^\s<>"\']+\z#i', $url) === 1 ? $url : null;
    }
}
