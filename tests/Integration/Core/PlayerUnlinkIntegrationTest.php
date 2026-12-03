<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Players\Events\PlayerUnlinked;
use Flute\Core\Players\Exceptions\UnlinkRefused;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerUnlinkIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<string> */
    private array $refs = [];

    public function test_the_owner_unlinks_a_game_identity_and_everyone_hears_it(): void
    {
        $this->boot();
        $user = $this->user(password: true);
        $uuid = $this->uuid();
        $identity = $this->link($user, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $uuid));
        $playerId = $identity->player->id;
        $heard = [];
        events()->addListener(PlayerUnlinked::NAME, static function (PlayerUnlinked $e) use (&$heard): void {
            $heard[] = [$e->playerId, $e->userId, $e->identityType, $e->identityValue];
        });

        app(PlayerAccountLinker::class)->unlink($user, $identity->id);

        self::assertSame([[$playerId, $user->id, PlayerIdentity::TYPE_MINECRAFT, $uuid]], $heard);
        self::assertNull(PlayerIdentity::findByPK($identity->id));
        self::assertNull(app(PlayerService::class)->resolvePlayer(new IdentityRef(
            PlayerIdentity::TYPE_MINECRAFT,
            $uuid,
        )));
        self::assertNull(app(LinkAccounts::class)->userFor(new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $uuid)));
        self::assertSame(
            $playerId,
            app(PlayerService::class)->resolvePlayer(
                new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id),
            )?->id,
            'The account keeps its player.',
        );
        $audit = db()
            ->select('payload', 'actor_id')
            ->from('audit_logs')
            ->where('action', 'players.unlink')
            ->where('entity_id', (string) $playerId)
            ->fetchAll();
        self::assertCount(1, $audit);
        self::assertSame($user->id, (int) $audit[0]['actor_id']);
        self::assertStringContainsString($uuid, (string) $audit[0]['payload']);
    }

    public function test_the_steam_the_account_signs_in_with_is_refused(): void
    {
        $this->boot();
        $user = $this->user(password: true);
        $steam = '7656119' . random_int(1000000000, 9999999999);
        $identity = $this->link($user, new IdentityRef(PlayerIdentity::TYPE_STEAM, $steam));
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
        $login = new UserSocialNetwork();
        $login->user = $user;
        $login->socialNetwork = $network;
        $login->value = $steam;
        $login->save();
        $user->socialNetworks = [$login];

        try {
            self::assertSame('sign_in', $this->refusal($user, $identity->id));
            self::assertNotNull(PlayerIdentity::findByPK($identity->id));
        } finally {
            $login->delete();
            if ($ownNetwork) {
                $network->delete();
            }
        }
    }

    public function test_an_account_that_signs_in_only_from_the_game_keeps_its_last_identity(): void
    {
        $this->boot();
        $user = $this->user(password: false);
        $first = $this->link($user, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $this->uuid()));

        self::assertSame('last_login', $this->refusal($user, $first->id));

        $second = $this->link($user, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $this->uuid()));
        app(PlayerAccountLinker::class)->unlink($user, $first->id);

        self::assertNull(PlayerIdentity::findByPK($first->id));
        self::assertSame('last_login', $this->refusal($user, $second->id));
    }

    public function test_a_merged_account_that_signs_in_only_from_the_game_keeps_the_identity(): void
    {
        $this->boot();
        $owner = $this->user(password: true);
        $gameOnly = $this->user(password: false);
        $identity = $this->link($owner, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $this->uuid()));
        db()
            ->insert('player_identities')
            ->values([
                'player_id' => $identity->player->id,
                'type' => PlayerIdentity::TYPE_USER,
                'external_ref' => (string) $gameOnly->id,
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        self::assertSame('last_login', $this->refusal($owner, $identity->id));
    }

    public function test_unlinking_from_a_merged_player_keeps_every_account_on_it(): void
    {
        $this->boot();
        $owner = $this->user(password: true);
        $other = $this->user(password: true);
        $identity = $this->link($owner, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $this->uuid()));
        $playerId = $identity->player->id;
        db()
            ->insert('player_identities')
            ->values([
                'player_id' => $playerId,
                'type' => PlayerIdentity::TYPE_USER,
                'external_ref' => (string) $other->id,
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        app(PlayerAccountLinker::class)->unlink($other, $identity->id);

        self::assertNull(PlayerIdentity::findByPK($identity->id));
        $accounts = db()
            ->select()
            ->from('player_identities')
            ->where('player_id', $playerId)
            ->where('type', PlayerIdentity::TYPE_USER)
            ->count();
        self::assertSame(2, $accounts);
        foreach ([$owner, $other] as $account) {
            self::assertSame(
                $playerId,
                app(PlayerService::class)->resolvePlayer(
                    new IdentityRef(PlayerIdentity::TYPE_USER, (string) $account->id),
                )?->id,
            );
        }
    }

    public function test_someone_elses_identity_and_the_account_row_itself_are_not_linked(): void
    {
        $this->boot();
        $owner = $this->user(password: true);
        $stranger = $this->user(password: true);
        $identity = $this->link($owner, new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $this->uuid()));
        $accountRow = PlayerIdentity::findOne([
            'type' => PlayerIdentity::TYPE_USER,
            'externalRef' => (string) $owner->id,
        ]);

        self::assertSame('not_linked', $this->refusal($stranger, $identity->id));
        self::assertSame('not_linked', $this->refusal($owner, (int) $accountRow?->id));
        self::assertSame('not_linked', $this->refusal($owner, 0));
        self::assertNotNull(PlayerIdentity::findByPK($identity->id));
    }

    protected function tearDown(): void
    {
        if ($this->users !== []) {
            $refs = [...$this->refs, ...array_map('strval', $this->users)];
            $playerIds = array_column(
                db()
                    ->select('player_id')
                    ->from('player_identities')
                    ->where('external_ref', 'IN', new Parameter($refs))
                    ->fetchAll(),
                'player_id',
            );
            if ($playerIds !== []) {
                db()->delete('player_identities')->where('player_id', 'IN', new Parameter($playerIds))->run();
                db()->delete('players')->where('id', 'IN', new Parameter($playerIds))->run();
                db()
                    ->delete('audit_logs')
                    ->where('action', 'players.unlink')
                    ->where('entity_id', 'IN', new Parameter(array_map('strval', $playerIds)))
                    ->run();
            }
            db()->delete('users')->where('id', 'IN', new Parameter($this->users))->run();
        }

        parent::tearDown();
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    private function user(bool $password): User
    {
        $user = new User();
        $user->name = 'PHPUnit Unlink';
        $user->email = 'phpunit_unlink_' . bin2hex(random_bytes(6)) . '@example.test';
        if ($password) {
            $user->setPassword(bin2hex(random_bytes(8)));
        }
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    private function link(User $user, IdentityRef $ref): PlayerIdentity
    {
        $this->refs[] = $ref->value;
        $linked = app(LinkAccounts::class)->link($user, $ref, 'In game');
        self::assertNotNull($linked);

        $identity = PlayerIdentity::findOne(['type' => $ref->type, 'externalRef' => $ref->value]);
        self::assertInstanceOf(PlayerIdentity::class, $identity);

        return $identity;
    }

    private function refusal(User $user, int $identityId): ?string
    {
        try {
            app(PlayerAccountLinker::class)->unlink($user, $identityId);
        } catch (UnlinkRefused $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));
        $hex[12] = '4';

        return (
            substr($hex, 0, 8)
            . '-'
            . substr($hex, 8, 4)
            . '-'
            . substr($hex, 12, 4)
            . '-'
            . substr($hex, 16, 4)
            . '-'
            . substr($hex, 20)
        );
    }
}
