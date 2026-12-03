<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

final class InboxPage
{
    /**
     * @param list<InboxItem> $items
     * @param ?int $total null when the source cannot count cheaply
     */
    public function __construct(
        public readonly array $items = [],
        public readonly ?int $total = null,
        public readonly bool $hasMore = false,
    ) {
    }

    public function find(string $id): ?InboxItem
    {
        foreach ($this->items as $item) {
            if ($item->id === $id) {
                return $item;
            }
        }

        return null;
    }

    public static function empty(): self
    {
        return new self([], 0);
    }
}
