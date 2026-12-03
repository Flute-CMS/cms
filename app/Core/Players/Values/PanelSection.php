<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/** A titled list a module adds to the moderator's player panel: linked accounts, punishments, demos. */
final class PanelSection
{
    /**
     * @param list<PanelRow> $rows
     * @param ?string $allUrl where the full list opens, when the section shows only the latest
     * @param ?int $count the whole length of the list when the rows are only the latest (or none: a tally)
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly array $rows = [],
        public readonly ?string $allUrl = null,
        public readonly int $order = 100,
        public readonly ?int $count = null,
    ) {
    }

    public function length(): int
    {
        return $this->count ?? count($this->rows);
    }
}
