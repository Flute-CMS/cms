<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Support;

/**
 * How the owner arranged the profile «Overview»: card order, widths on a 12-column grid and what is hidden.
 * A card the arrangement does not name follows the named ones in its own order, at the grid's width.
 */
final class ProfileOverviewLayout
{
    public const GRID = 12;

    public const SPANS = [3, 4, 6, 8, 12];

    public const COLUMNS = [2, 3, 4];

    public const DEFAULT_COLUMNS = 3;

    public const MAX_CARDS = 200;

    private const ID = '/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,63}$/';

    /**
     * @param array<string, array{span: int, hidden: bool}> $cards in display order; span 0 = the grid's width
     */
    private function __construct(
        public readonly int $columns,
        public readonly array $cards,
    ) {
    }

    /** Reads a stored or posted arrangement; an entry it cannot read is dropped. */
    public static function parse(mixed $raw): self
    {
        $raw = is_array($raw) ? $raw : [];
        $columns = (int) ( $raw['columns'] ?? 0 );
        $cards = [];

        foreach (array_slice(is_array($raw['cards'] ?? null) ? $raw['cards'] : [], 0, self::MAX_CARDS) as $row) {
            $id = is_array($row) ? $row['id'] ?? null : null;
            if (!is_string($id) || preg_match(self::ID, $id) !== 1) {
                continue;
            }
            $span = (int) ( $row['span'] ?? 0 );
            $cards[$id] = [
                'span' => in_array($span, self::SPANS, true) ? $span : 0,
                'hidden' => ( $row['hidden'] ?? false ) === true,
            ];
        }

        return new self(in_array($columns, self::COLUMNS, true) ? $columns : self::DEFAULT_COLUMNS, $cards);
    }

    /**
     * @return array{columns: int, cards: list<array{id: string, span: int, hidden: bool}>}
     */
    public function toArray(): array
    {
        $cards = [];
        foreach ($this->cards as $id => $card) {
            $cards[] = ['id' => $id] + $card;
        }

        return ['columns' => $this->columns, 'cards' => $cards];
    }

    /** Entries of `$other` this arrangement does not name are kept after its own: a card of a module switched off keeps its width and visibility. */
    public function keeping(self $other): self
    {
        return new self($this->columns, $this->cards + $other->cards);
    }

    /** Columns of the grid the card takes, out of {@see GRID}. */
    public function span(string $id, bool $wide): int
    {
        return $this->cards[$id]['span'] ?? 0 ?: ( $wide ? self::GRID : intdiv(self::GRID, $this->columns) );
    }

    public function chosenSpan(string $id): int
    {
        return $this->cards[$id]['span'] ?? 0;
    }

    public function isHidden(string $id): bool
    {
        return $this->cards[$id]['hidden'] ?? false;
    }

    public function position(string $id): ?int
    {
        $position = array_search($id, array_keys($this->cards), true);

        return $position === false ? null : $position;
    }
}
