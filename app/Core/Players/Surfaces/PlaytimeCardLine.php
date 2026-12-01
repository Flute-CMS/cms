<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\Values\CardLine;

/**
 * Play time and last-seen line on the player card; absent for a player no linked server has ever seen.
 */
final class PlaytimeCardLine implements PlayerCardLine
{
    public function __construct(
        private readonly PlayerPresence $presence,
    ) {
    }

    public function provide(Player $player, ?User $viewer): ?CardLine
    {
        $last = $this->presence->lastSeen($player);
        if ($last === null) {
            return null;
        }

        return new CardLine(
            __('gamelink.presence.playtime'),
            __('gamelink.presence.summary', [
                'time' => self::duration($this->presence->timeOn($player)),
                'date' => $last->format('d.m.Y H:i'),
            ]),
            icon: 'sl.linear.clock-circle',
            order: 20,
        );
    }

    public static function duration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return (
            $hours > 0
                ? __('gamelink.presence.hours', ['h' => $hours, 'm' => $minutes])
                : __('gamelink.presence.minutes', ['m' => $minutes])
        );
    }
}
