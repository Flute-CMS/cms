<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Support\UserData;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** What a profile keeps about an account is read again the moment the data behind it changes. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserDataTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                db()->delete('user_write_restrictions')->where('reason', 'user-data-test')->run();
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_kept_until_the_account_changes(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->account(0);
        $calls = 0;
        $read = static function () use ($user, &$calls): int {
            return UserData::remember('test.header', [$user->id], static function () use (&$calls): int {
                return ++$calls;
            });
        };

        self::assertSame(1, $read());
        self::assertSame(1, $read(), 'kept between reads');

        UserData::changed($user->id);
        self::assertSame(2, $read(), 'a change is seen at once');

        UserData::changed($user->id + 1);
        self::assertSame(2, $read(), 'another account changing does not touch it');

        UserData::changedAll();
        self::assertSame(3, $read(), 'a change for everyone reaches it');
    }

    public function test_a_list_reads_kept_accounts_at_once_and_asks_only_about_the_rest(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        [$a, $b] = [$this->account(0), $this->account(0)];
        $asked = [];
        $read = static function () use ($a, $b, &$asked): array {
            return UserData::rememberEach('test.list', [$a->id, $b->id], static function (array $missing) use (
                &$asked,
            ): array {
                $asked[] = $missing;

                return array_combine($missing, array_map(static fn(int $id): string => 'v' . $id, $missing));
            });
        };

        $first = $read();
        self::assertSame([[$a->id, $b->id]], $asked, 'one batch for the misses');
        self::assertSame($first, $read(), 'both kept');
        self::assertCount(1, $asked);

        UserData::changed($b->id);
        $read();
        self::assertSame([$b->id], $asked[1], 'only the changed account is asked again');
    }

    public function test_an_entity_of_the_account_renews_it_when_saved(): void
    {
        $app = $this->bootApp('/');
        // The hook is part of the compiled schema: a schema cached before the entity had it would not fire.
        $app->get(DatabaseConnection::class)->recompileOrmSchema(false);
        $user = $this->account(0);
        $calls = 0;
        $read = static function () use ($user, &$calls): int {
            return UserData::remember('test.badges', [$user->id], static function () use (&$calls): int {
                return ++$calls;
            });
        };
        self::assertSame(1, $read());

        $restriction = new WriteRestriction();
        $restriction->userId = $user->id;
        $restriction->reason = 'user-data-test';
        $restriction->saveOrFail();

        self::assertSame(2, $read(), 'a restriction written for the account renews what profiles keep');
    }

    public function test_a_player_changing_renews_its_account_before_the_next_read(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->account(0);
        $player = app(\Flute\Core\Players\PlayerService::class)->findOrCreate(
            new \Flute\Core\Players\Values\IdentityRef(
                \Flute\Core\Database\Entities\PlayerIdentity::TYPE_USER,
                (string) $user->id,
            ),
        );
        self::assertNotNull($player);
        $calls = 0;
        $read = static function () use ($user, &$calls): int {
            return UserData::remember('test.playing', [$user->id], static function () use (&$calls): int {
                return ++$calls;
            });
        };
        self::assertSame(1, $read());

        // A server reporting many players asks once for all their accounts, before anything is read again.
        UserData::playersChanged($player->id, $player->id + 100_000);
        UserData::playersChanged($player->id);
        self::assertSame(2, $read(), 'the account of a player that changed is read again');
        self::assertSame(2, $read(), 'and kept after that');

        db()->delete('player_identities')->where('player_id', $player->id)->run();
        db()->delete('players')->where('id', $player->id)->run();
    }
}
