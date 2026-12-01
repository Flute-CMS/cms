<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Surfaces\WriteRestrictionBadge;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The restriction badge of a list of players costs the same number of queries whatever its length. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerListPreloadTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $players = [];

    public function test_badges_of_4_and_of_32_players_cost_the_same_queries(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_BADGE, $app->get(WriteRestrictionBadge::class));
        $card = new PlayerCard($registry, new PlayerTimeline($registry));

        $few = $this->players($app->get(PlayerService::class), 4);
        $many = $this->players($app->get(PlayerService::class), 32);

        $forFew = $this->countQueries(static fn(): array => $card->badgesOf($few, null, static fn(): bool => true));
        $forMany = $this->countQueries(static fn(): array => $card->badgesOf($many, null, static fn(): bool => true));

        self::assertCount(32, $forMany['result']);
        self::assertSame($forFew['count'], $forMany['count']);
        self::assertLessThanOrEqual(3, $forMany['count']);
    }

    /** @return list<Player> */
    private function players(PlayerService $service, int $count): array
    {
        $players = [];
        for ($i = 0; $i < $count; $i++) {
            $user = new User();
            $user->name = 'PHPUnit Preload';
            $user->email = 'phpunit_preload_' . bin2hex(random_bytes(6)) . '@example.test';
            $user->verified = true;
            $user->approved = true;
            $user->save();
            $this->users[] = $user->id;
            $players[] = $service->findOrCreate(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id));
            $this->players[] = end($players)->id;
        }

        return $players;
    }

    protected function tearDown(): void
    {
        if ($this->players !== []) {
            db()->delete('player_identities')->where('player_id', 'IN', new Parameter($this->players))->run();
            db()->delete('players')->where('id', 'IN', new Parameter($this->players))->run();
            db()->delete('users')->where('id', 'IN', new Parameter($this->users))->run();
        }

        parent::tearDown();
    }

    /**
     * @param callable(): mixed $work
     * @return array{count: int, result: mixed}
     */
    private function countQueries(callable $work): array
    {
        $before = (int) db()->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
        $result = $work();
        $after = (int) db()->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];

        return ['count' => $after - $before - 1, 'result' => $result];
    }
}
