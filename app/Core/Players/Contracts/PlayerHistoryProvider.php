<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Values\HistoryCursor;
use Flute\Core\Players\Values\HistoryPage;

interface PlayerHistoryProvider
{
    /**
     * Stable id of this timeline source (module key, eg. "example").
     */
    public function source(): string;

    /**
     * One page of events, newest first; `cursor` is the opaque token of the previous page, never a range scan.
     */
    public function events(Player $player, HistoryCursor $cursor): HistoryPage;
}
