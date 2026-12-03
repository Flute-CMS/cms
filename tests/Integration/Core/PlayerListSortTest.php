<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Players\Queries\PlayerListQuery;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Every sortable column of the Players list sorts — the joined `users` row shares column names with the union. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerListSortTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $players = [];

    /** @return iterable<string, array{string, string}> */
    public static function sorts(): iterable
    {
        foreach (['name', 'createdAt', 'lastSeenAt'] as $sort) {
            foreach (['asc', 'desc'] as $dir) {
                yield "{$sort} {$dir}" => [$sort, $dir];
            }
        }
    }

    #[DataProvider('sorts')]
    public function test_sorts_by_column(string $sort, string $dir): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $tag = 'phpunit_sort_' . bin2hex(random_bytes(4));
        foreach (['b', 'a', 'c'] as $suffix) {
            $user = new User();
            $user->name = $tag . '_' . $suffix;
            $user->email = $tag . '_' . $suffix . '@example.test';
            $user->verified = true;
            $user->approved = true;
            $user->save();
            $this->users[] = $user->id;
            $this->players[] = $app->get(PlayerService::class)->findOrCreate(
                new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id),
            )->id;
        }

        $state = TableState::fromQuery(
            ['sort' => $sort, 'dir' => $dir, 'q' => $tag],
            '',
            ['lastSeenAt', 'createdAt', 'name'],
        );
        $rows = ( new PlayerListQuery() )->paginate($state)['rows'];

        self::assertCount(3, $rows);
        if ($sort === 'name') {
            $names = array_column($rows, 'name');
            $expected = [$tag . '_a', $tag . '_b', $tag . '_c'];
            self::assertSame($dir === 'asc' ? $expected : array_reverse($expected), $names);
        }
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
}
