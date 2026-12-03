<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Players\Contracts\PlayerStanding;
use Flute\Core\Players\PlayerStandings;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

/**
 * Asks every provider for bans in one call per list, without knowing which module keeps them.
 */
final class PlayerStandingsTest extends FluteTestCase
{
    public function test_bans_of_every_provider_are_merged_per_player_and_server(): void
    {
        $provider = static fn(array $answer): PlayerStanding => new class($answer) implements PlayerStanding {
            /** @var list<list<int>> */
            public array $asked = [];

            public function __construct(
                private readonly array $answer,
            ) {
            }

            public function bannedOn(array $playerIds): array
            {
                $this->asked[] = $playerIds;

                return $this->answer;
            }
        };
        $first = $provider([1 => [3, 5], 2 => [0, 4], 99 => [1]]);
        $second = $provider([1 => [5, 7], 4 => []]);

        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_STANDING, $first);
        $registry->add(SurfaceKeys::PLAYER_STANDING, $second);
        $registry->add(SurfaceKeys::PLAYER_STANDING, new \stdClass());
        $standings = new PlayerStandings($registry);

        $banned = $standings->bannedOn([1, 2, 3, 4, 1]);

        self::assertSame([1 => [3, 5, 7], 2 => [PlayerStanding::EVERYWHERE]], $banned);
        self::assertSame([[1, 2, 3, 4]], $first->asked, 'one call for the whole list');
        self::assertTrue(PlayerStandings::holds($banned, 1, 7));
        self::assertFalse(PlayerStandings::holds($banned, 1, 4));
        self::assertTrue(PlayerStandings::holds($banned, 2, 123), 'a ban on every server');
        self::assertFalse(PlayerStandings::holds($banned, 3, 3));

        self::assertSame(
            [],
            ( new PlayerStandings(new SurfaceRegistry()) )->bannedOn([1, 2]),
            'no provider: nobody is banned',
        );
        self::assertSame([], $standings->bannedOn([]));
    }
}
