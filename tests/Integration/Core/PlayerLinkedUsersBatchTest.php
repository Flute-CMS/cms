<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Player to account for a whole list: two queries however long the list is, and per-player lookups after that cost none.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerLinkedUsersBatchTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $players = [];

    public function test_accounts_of_a_list_of_players_are_found_in_two_queries_and_remembered(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(PlayerService::class);

        $players = [];
        for ($i = 0; $i < 6; $i++) {
            $user = new User();
            $user->name = 'PHPUnit Batch';
            $user->email = 'phpunit_batch_' . bin2hex(random_bytes(6)) . '@example.test';
            $user->verified = true;
            $user->approved = true;
            $user->save();
            $this->users[] = $user->id;
            $players[] = $service->findOrCreate(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id));
        }
        $players[] = $service->findOrCreate(
            new IdentityRef(PlayerIdentity::TYPE_STEAM, '7656119' . random_int(1000000000, 9999999999)),
        );
        $this->players = array_map(static fn($player): int => $player->id, $players);

        $queries = $this->countQueries(static fn(): array => PlayerService::linkedUsers($players));
        self::assertSame(2, $queries['count']);

        $linked = $queries['result'];
        self::assertCount(7, $linked);
        self::assertSame($this->users[0], $linked[$players[0]->id]?->id);
        self::assertNull($linked[$players[6]->id], 'a player without an account');

        $after = $this->countQueries(static function () use ($players): void {
            foreach ($players as $player) {
                PlayerService::linkedUser($player);
            }
            PlayerService::linkedUsers($players);
        });
        self::assertSame(0, $after['count'], 'answered from memory');

        $byId = $this->countQueries(static fn(): ?User => PlayerService::linkedUserOf($players[1]->id));
        self::assertSame([0, $this->users[1]], [$byId['count'], $byId['result']?->id], 'by id, from the same memory');

        PlayerService::forgetLinkedUsers();
        $fresh = $this->countQueries(static fn(): ?User => PlayerService::linkedUserOf($players[1]->id));
        self::assertSame([2, $this->users[1]], [$fresh['count'], $fresh['result']?->id], 'a link change is read again');
    }

    public function test_players_of_many_accounts_come_together_and_none_is_made_up(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(PlayerService::class);

        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $user = new User();
            $user->name = 'PHPUnit Many';
            $user->email = 'phpunit_many_' . bin2hex(random_bytes(6)) . '@example.test';
            $user->verified = true;
            $user->approved = true;
            $user->save();
            $this->users[] = $user->id;
            $users[] = $user;
        }
        $first = $service->findOrCreate(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $users[0]->id));
        $second = $service->findOrCreate(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $users[1]->id));
        $this->players = [$first->id, $second->id];

        $many = $service->playersOfMany($users);

        self::assertSame([$users[0]->id, $users[1]->id, $users[2]->id], array_keys($many));
        self::assertSame([$first->id], array_map(static fn($p): int => $p->id, $many[$users[0]->id]));
        self::assertSame([$second->id], array_map(static fn($p): int => $p->id, $many[$users[1]->id]));
        self::assertSame([], $many[$users[2]->id], 'an account that played nowhere has no made-up player here');
    }

    protected function tearDown(): void
    {
        if ($this->players !== []) {
            db()
                ->delete('player_identities')
                ->where('player_id', 'IN', new \Cycle\Database\Injection\Parameter($this->players))
                ->run();
            db()
                ->delete('players')
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($this->players))
                ->run();
        }
        foreach ($this->users as $id) {
            db()->delete('users', ['id' => $id])->run();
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

        // The second SHOW is itself a statement of the session.
        return ['count' => $after - $before - 1, 'result' => $result];
    }
}
