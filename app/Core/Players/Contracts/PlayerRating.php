<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

/**
 * A rating of accounts by what a module counts (wins, points, places), used to order players by strength.
 * Registered under {@see \Flute\Core\Surfaces\SurfaceKeys::PLAYER_RATING}.
 */
interface PlayerRating
{
    /** A stable key the reader stores: `<module>.<name>`. */
    public function key(): string;

    /** Translation key or plain text an administrator picks the rating by. */
    public function label(): string;

    /**
     * One query for the whole list.
     *
     * @param list<int> $userIds
     * @return array<int, float> user id → rating, higher is stronger; an account without one is absent
     */
    public function ratingsOf(array $userIds): array;
}
