<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A registered account becomes a player at once; a temporary account does not; linking twice is a no-op.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerAccountLinkerIntegrationTest extends IntegrationTestCase
{
    public function test_an_account_joining_the_player_known_by_its_steam_login_is_announced(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $players = $app->get(PlayerService::class);
        $steam = '7656119' . random_int(1000000000, 9999999999);
        $heard = [];
        events()->addListener(PlayerLinked::NAME, static function (PlayerLinked $e) use (&$heard): void {
            $heard[] = [$e->playerId, $e->userId, $e->identityType];
        });

        $network = SocialNetwork::findOne(['key' => 'Steam']);
        $ownNetwork = !$network instanceof SocialNetwork;
        if ($ownNetwork) {
            $network = new SocialNetwork();
            $network->key = 'Steam';
            $network->icon = '';
            $network->enabled = false;
            $network->allowToRegister = false;
            $network->save();
        }

        $gamer = new User();
        $gamer->name = 'PHPUnit Linker Steam';
        $gamer->save();
        $plain = new User();
        $plain->name = 'PHPUnit Linker Plain';
        $plain->save();
        $link = new UserSocialNetwork();
        $link->user = $gamer;
        $link->socialNetwork = $network;
        $link->value = $steam;
        $link->save();

        try {
            $known = $players->findOrCreate(new IdentityRef(PlayerIdentity::TYPE_STEAM, $steam), 'In game');
            $gamer->socialNetworks = [$link];

            events()->dispatch(new UserRegisteredEvent($gamer), UserRegisteredEvent::NAME);
            events()->dispatch(new UserRegisteredEvent($plain), UserRegisteredEvent::NAME);
            app(PlayerAccountLinker::class)->link($gamer);

            self::assertSame([[$known?->id, $gamer->id, PlayerIdentity::TYPE_STEAM]], $heard);
        } finally {
            $link->delete();
            if ($ownNetwork) {
                $network->delete();
            }
            $playerIds = array_column(
                db()
                    ->select('player_id')
                    ->from('player_identities')
                    ->where('external_ref', 'IN', new Parameter([$steam, (string) $gamer->id, (string) $plain->id]))
                    ->fetchAll(),
                'player_id',
            );
            foreach ($playerIds as $playerId) {
                db()->delete('player_identities', ['player_id' => $playerId])->run();
                db()->delete('players', ['id' => $playerId])->run();
            }
            db()
                ->delete('users')
                ->where('id', 'IN', new Parameter([$gamer->id, $plain->id]))
                ->run();
        }
    }

    public function test_a_renamed_account_renames_the_player_still_carrying_its_old_name(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $players = $app->get(PlayerService::class);

        $user = new User();
        $user->name = 'PHPUnit Rename Old';
        $user->login = 'phpunit_rename_' . bin2hex(random_bytes(4));
        $user->save();
        $ref = new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id);

        try {
            $player = $players->findOrCreate($ref, $user->name);
            $user->name = 'PHPUnit Rename New';
            $user->save();
            $players->accountRenamed($user, 'PHPUnit Rename Old');
            self::assertSame('PHPUnit Rename New', Player::findByPK($player?->id)?->name);

            $player->name = 'In game';
            $player->save();
            $user->name = 'PHPUnit Rename Third';
            $players->accountRenamed($user, 'PHPUnit Rename New');
            self::assertSame('In game', Player::findByPK($player->id)?->name, 'a name of its own stays');

            $player->name = $user->login;
            $player->save();
            $user->name = 'PHPUnit Rename Fourth';
            $players->accountRenamed($user, 'PHPUnit Rename Third');
            self::assertSame(
                'PHPUnit Rename Fourth',
                Player::findByPK($player->id)->name,
                'a player named after the login follows',
            );

            $steam = new UserSocialNetwork();
            $steam->socialNetwork = new SocialNetwork();
            $steam->socialNetwork->key = 'Steam';
            $steam->value = '7656119' . random_int(1_000_000_000, 9_999_999_999);
            $steam->name = 'Steam persona';
            $user->socialNetworks[] = $steam;
            $player->name = 'Steam persona';
            $player->save();
            $user->name = 'PHPUnit Rename Fifth';
            $players->accountRenamed($user, 'PHPUnit Rename Fourth');
            self::assertSame(
                'PHPUnit Rename Fifth',
                Player::findByPK($player->id)->name,
                'a player named after the Steam name the account came with follows',
            );
        } finally {
            $identity = PlayerIdentity::findOne([
                'type' => PlayerIdentity::TYPE_USER,
                'externalRef' => (string) $user->id,
            ]);
            if ($identity instanceof PlayerIdentity) {
                $playerId = $identity->player->id;
                db()->delete('player_identities', ['player_id' => $playerId])->run();
                db()->delete('players', ['id' => $playerId])->run();
            }
            db()->delete('users', ['id' => $user->id])->run();
        }
    }

    public function test_registration_links_the_account_to_a_player_once(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Linker';
        $user->email = 'phpunit_linker_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->save();

        $temp = new User();
        $temp->name = 'PHPUnit Linker Temp';
        $temp->isTemporary = true;
        $temp->save();

        try {
            events()->dispatch(new UserRegisteredEvent($user), UserRegisteredEvent::NAME);
            events()->dispatch(new UserRegisteredEvent($temp), UserRegisteredEvent::NAME);

            $identity = PlayerIdentity::findOne([
                'type' => PlayerIdentity::TYPE_USER,
                'externalRef' => (string) $user->id,
            ]);
            self::assertInstanceOf(PlayerIdentity::class, $identity, 'a registered account gets a player');
            self::assertSame('PHPUnit Linker', $identity->player->name);

            self::assertNull(
                PlayerIdentity::findOne(['type' => PlayerIdentity::TYPE_USER, 'externalRef' => (string) $temp->id]),
                'a temporary account is not a player',
            );

            self::assertNull(app(PlayerAccountLinker::class)->link($user), 'linking again is a no-op');
        } finally {
            foreach ([$user, $temp] as $u) {
                $identity = PlayerIdentity::findOne([
                    'type' => PlayerIdentity::TYPE_USER,
                    'externalRef' => (string) $u->id,
                ]);
                $player = $identity?->player;
                $identity?->delete();
                if ($player instanceof Player) {
                    $player->delete();
                }
                $u->delete();
            }
        }
    }
}
