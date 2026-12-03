<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Players\Values\CellValue;
use Flute\Core\Players\Values\ColumnDef;

/**
 * A module-owned column in the players directory. Values are resolved for the
 * whole page in one call — a per-row hook would put a module query inside the
 * core's render loop.
 */
interface PlayerListColumn
{
    public function column(): ColumnDef;

    /**
     * @param list<int> $playerIds
     * @return array<int, CellValue|null> keyed by player id; missing = empty cell
     */
    public function values(array $playerIds): array;
}
