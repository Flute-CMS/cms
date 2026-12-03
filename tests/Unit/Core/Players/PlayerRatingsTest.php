<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Players\Contracts\PlayerRating;
use Flute\Core\Players\PlayerRatings;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

/** A module orders players by strength through a rating another module keeps, without knowing which one. */
final class PlayerRatingsTest extends FluteTestCase
{
    public function test_a_rating_is_read_by_its_key_for_the_whole_list_and_a_failing_one_gives_nothing(): void
    {
        $rating = static fn(string $key, array|RuntimeException $answer): PlayerRating => new class(
            $key,
            $answer,
        ) implements PlayerRating {
            /** @var list<list<int>> */
            public array $asked = [];

            public function __construct(
                private readonly string $id,
                private readonly array|RuntimeException $answer,
            ) {
            }

            public function key(): string
            {
                return $this->id;
            }

            public function label(): string
            {
                return 'Rating ' . $this->id;
            }

            public function ratingsOf(array $userIds): array
            {
                $this->asked[] = $userIds;
                if ($this->answer instanceof RuntimeException) {
                    throw $this->answer;
                }

                return $this->answer;
            }
        };
        $wins = $rating('example.wins', [1 => 12, 2 => 3.5, 99 => 40, 3 => 'x']);
        $twin = $rating('example.wins', [1 => 0]);
        $broken = $rating('example.broken', new RuntimeException('down'));

        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_RATING, $wins);
        $registry->add(SurfaceKeys::PLAYER_RATING, $twin);
        $registry->add(SurfaceKeys::PLAYER_RATING, $broken);
        $registry->add(SurfaceKeys::PLAYER_RATING, new \stdClass());
        $ratings = new PlayerRatings($registry);

        self::assertSame(
            ['example.wins' => 'Rating example.wins', 'example.broken' => 'Rating example.broken'],
            $ratings->sources(),
        );
        self::assertSame(
            [1 => 12.0, 2 => 3.5],
            $ratings->of('example.wins', [1, 2, 3, 1]),
            'asked ids only, numbers only',
        );
        self::assertSame([[1, 2, 3]], $wins->asked, 'one call for the whole list');
        self::assertSame([], $twin->asked, 'the first of one key is the one read');
        self::assertSame([], $ratings->of('example.broken', [1]));
        self::assertSame([], $ratings->of('example.gone', [1]));
        self::assertSame([], ( new PlayerRatings(new SurfaceRegistry()) )->sources());
    }
}
