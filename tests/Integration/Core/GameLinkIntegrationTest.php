<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Events\GameLinkEventReceived;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkClaims;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Api\GameLink\LinkWallet;
use Flute\Core\Api\GameLink\Menu\CoreMenuContributor;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuContext;
use Flute\Core\Api\GameLink\Menu\MenuOverrides;
use Flute\Core\Api\GameLink\ProfileLinkBlock;
use Flute\Core\Api\Http\Middleware\LinkSignedResponseMiddleware;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\Events\PlayerMerged;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Tests\Integration\Core\Fixtures\GameLinkTestMenuContributor;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PresenceRows;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

/**
 * GameLink against a real database: the delivery queue, link codes, balance charges, the menu and events.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameLinkIntegrationTest extends IntegrationTestCase
{
    private const UUID = '069a79f4-44e9-4726-a5be-fca90e38aaf5';

    /** @var list<int> */
    private array $users = [];

    private ?Server $server = null;

    public function test_two_concurrent_claims_never_hand_out_the_same_row(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $queue = app(CommandDeliveryQueue::class);
            $ids = [];
            for ($i = 0; $i < 30; $i++) {
                $ids[] = $queue->enqueueCommand($server->id, 'say ' . $i, 'phpunit')->id;
            }

            [$a, $b] = $this->race((string) $server->id);

            self::assertSame([], array_values(array_intersect($a, $b)), 'a row was claimed twice');
            $all = array_merge($a, $b);
            sort($all);
            self::assertSame($ids, $all);
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_answer_is_signed_only_for_a_known_server_that_sent_a_nonce(): void
    {
        $this->boot();
        $server = $this->server();
        $token = app(ServerConnectTokenService::class)->reset($server);
        $nonce = bin2hex(random_bytes(16));
        $body = '{"ok":true,"data":{"next_sync":30}}';
        $ask = static function (array $headers) use ($body): Response {
            $request = FluteRequest::create('/api/v1/link/sync', 'POST');
            $request->headers->add($headers);

            return ( new LinkSignedResponseMiddleware() )->handle(
                $request,
                static fn(): Response => new Response($body, 429),
            );
        };

        try {
            $keyId = LinkSignature::keyId(LinkSignature::keyFromToken($token));
            $sealed = json_decode(
                (string) $ask([
                    LinkSignature::HEADER_KEY => $keyId,
                    LinkSignature::HEADER_NONCE => $nonce,
                ])->getContent(),
                true,
            );
            self::assertSame($body, $sealed['signed']);
            self::assertSame(
                LinkSignature::signResponse(LinkSignature::keyFromToken($token), $nonce, 429, $body),
                $sealed['signature'],
            );

            self::assertSame($body, $ask([LinkSignature::HEADER_KEY => $keyId])->getContent(), 'no nonce');
            self::assertSame(
                $body,
                $ask([
                    LinkSignature::HEADER_KEY => str_repeat('0', 32),
                    LinkSignature::HEADER_NONCE => $nonce,
                ])->getContent(),
                'an unknown key has nothing to sign with',
            );
            self::assertSame(
                $body,
                $ask([
                    'Authorization' => 'Bearer ' . $token,
                    LinkSignature::HEADER_NONCE => $nonce,
                ])->getContent(),
                'the token names no server',
            );
            self::assertSame(
                $body,
                $ask([LinkSignature::HEADER_KEY => $keyId, LinkSignature::HEADER_NONCE => 'short'])->getContent(),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_signature_replay_guard_normalizes_and_is_atomic(): void
    {
        $this->boot();
        $sig = 'sha256=' . bin2hex(random_bytes(32));

        self::assertTrue(LinkSignature::consume($sig));
        self::assertFalse(LinkSignature::consume($sig), 'same signature twice');
        self::assertFalse(LinkSignature::consume(strtoupper($sig)), 'upper-case hex is the same signature');
        self::assertFalse(LinkSignature::consume('  ' . $sig . "\n"), 'padding is the same signature');

        $fresh = 'sha256=' . bin2hex(random_bytes(32));
        [$a, $b] = $this->race('consume', $fresh);
        self::assertSame(1, count(array_filter([$a[0], $b[0]])), 'exactly one concurrent consume wins');
    }

    public function test_require_online_expiry_and_acks(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $queue = app(CommandDeliveryQueue::class);
            $player = new IdentityRef('minecraft', str_replace('-', '', self::UUID));
            $online = $queue->enqueueAction(
                $server->id,
                'notify.player',
                ['text' => 'hi'],
                'phpunit',
                player: $player,
                requireOnline: true,
            );
            $expired = $queue->enqueueCommand(
                $server->id,
                'say late',
                'phpunit',
                expiresAt: new DateTimeImmutable('-1 minute'),
            );

            self::assertSame([], $queue->claimBatch($server->id, 10, []), 'offline player gets nothing');
            self::assertSame(CommandDelivery::STATUS_EXPIRED, $queue->status($expired->id));

            $rows = $queue->claimBatch($server->id, 10, [self::UUID]);
            self::assertSame([$online->id], array_map(static fn(array $r): int => (int) $r['id'], $rows));
            $token = (string) $rows[0]['claim_token'];

            self::assertSame(CommandDeliveryQueue::IGNORED, $queue->ack($server->id, $online->id, 'stale', 'done'));
            self::assertSame(CommandDeliveryQueue::IGNORED, $queue->ack(
                $server->id + 999,
                $online->id,
                $token,
                'done',
            ));

            self::assertSame('pending', $queue->ack(
                $server->id,
                $online->id,
                $token,
                'deferred',
                'player_offline',
                60,
            ));
            $row = db()->select()->from('command_deliveries')->where('id', $online->id)->run()->fetch();
            self::assertSame(0, (int) $row['attempts'], 'deferred must not spend an attempt');
            self::assertNotNull($row['not_before']);
            self::assertSame([], $queue->claimBatch($server->id, 10, [self::UUID]), 'retry_in holds it back');

            db()->update('command_deliveries', ['not_before' => null], ['id' => $online->id])->run();
            $token = (string) $queue->claimBatch($server->id, 10, [self::UUID])[0]['claim_token'];
            self::assertSame('pending', $queue->ack($server->id, $online->id, $token, 'failed', 'boom'));
            $token = (string) $queue->claimBatch($server->id, 10, [self::UUID])[0]['claim_token'];
            self::assertSame('failed', $queue->ack($server->id, $online->id, $token, 'failed', 'unsupported_action'));
            self::assertSame('failed', $queue->ack($server->id, $online->id, $token, 'failed', 'unsupported_action'));

            $done = $queue->enqueueCommand($server->id, 'say ok', 'phpunit');
            $token = (string) $queue->claimBatch($server->id, 10)[0]['claim_token'];
            self::assertSame('done', $queue->ack($server->id, $done->id, $token, 'done'));
            self::assertSame('done', $queue->ack($server->id, $done->id, $token, 'done'), 'repeated ack is idempotent');
        } finally {
            $this->cleanup();
        }
    }

    public function test_sync_delivers_substituted_commands_and_ack_closes_the_cycle(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $received = [];
            events()->addListener(GameLinkEventReceived::NAME, static function (GameLinkEventReceived $e) use (
                &$received,
            ): void {
                $received[] = $e->type . ':' . $e->identity?->value;
            });

            $delivery = app(CommandDeliveryQueue::class)->enqueueCommand(
                $server->id,
                'lp user {player} parent add vip',
                'phpunit',
                player: new IdentityRef('minecraft', self::UUID),
                playerName: 'Notch"; op x',
            );

            $sync = app(LinkSyncService::class);
            $out = $sync->sync($server, [
                'platform' => [
                    'game' => 'minecraft',
                    'capabilities' => ['actions' => ['raw'], 'menu' => ['images' => 1]],
                ],
                'players' => [['identity' => ['type' => 'minecraft', 'value' => self::UUID], 'name' => 'Notch']],
                'events' => [['type' => 'player.join', 'identity' => 'minecraft:' . self::UUID], ['type' => '']],
            ]);

            self::assertSame(['player.join:' . self::UUID], $received);
            self::assertSame(LinkSyncService::FAST_INTERVAL, $out['next_sync']);
            self::assertCount(1, $out['commands']);
            self::assertSame('lp user Notch_op_x parent add vip', $out['commands'][0]['command']);
            self::assertSame(['raw'], LinkLiveState::actions($server->id));
            self::assertTrue(LinkLiveState::menu($server->id)['images']);

            $out = $sync->sync($server, [
                'full' => false,
                'acks' => [[
                    'id' => $delivery->id,
                    'claim_token' => $out['commands'][0]['claim_token'],
                    'status' => 'done',
                ]],
            ]);
            self::assertSame('done', app(CommandDeliveryQueue::class)->status($delivery->id));
            self::assertSame([], $out['commands']);
            self::assertSame(LinkSyncService::POPULATED_INTERVAL, $out['next_sync']);
            self::assertSame(
                [self::UUID],
                LinkLiveState::onlineValues(LinkLiveState::get($server->id)),
                'full=false keeps players',
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_claim_then_confirm_merges_the_game_profile_once(): void
    {
        $this->boot();
        $accounts = app(LinkAccounts::class);
        $claims = app(LinkClaims::class);
        $players = app(PlayerService::class);
        $owner = $this->user(0);
        $stranger = $this->user(0);
        $identity = $this->identity();
        $server = $this->server();

        try {
            // A game-only profile and the account's own player: confirming must merge them.
            $gamePlayer = $players->findOrCreate($identity, 'Notch');
            $players->findOrCreate(new IdentityRef('user', (string) $owner->id), 'Owner');

            $code = $accounts->issueCode($owner)->code;
            $claim = $claims->claim($identity, 'Notch', strtolower($code), $server);
            self::assertNull($claim->usedAt, 'The game only claims: nothing is linked yet.');
            self::assertNull($accounts->userFor($identity));
            self::assertSame($server->name, $claim->preview['server'] ?? null);
            self::assertSame('Notch', $claim->preview['player']['name'] ?? null);

            // Same identity again → same claim; the code is reserved for it.
            self::assertSame($claim->id, $claims->claim($identity, 'Notch', $code, $server)->id);
            $this->assertApiError('link_code_invalid', fn() => $claims->claim($this->identity(), 'X', $code, $server));
            self::assertNull($accounts->activeCode($owner), 'A claimed code is no longer shown as waiting.');

            // The confirmation card shows both sides; only the owner can answer.
            $block = ProfileLinkBlock::render($owner);
            self::assertStringContainsString('us-claim', $block);
            self::assertStringContainsString($code . ':claim', $block);
            $this->assertApiError('link_code_invalid', static fn() => $claims->confirm($stranger, $claim->id));

            $claims->confirm($owner, $claim->id);
            $claims->confirm($owner, $claim->id); // idempotent
            self::assertSame($owner->id, $accounts->userFor($identity)?->id);
            self::assertSame('Notch', $accounts->identitiesOf($owner)[0]->meta['name'] ?? null);
            self::assertSame(1, $this->rows('player_merges', ['loser_id' => $gamePlayer?->id]));
            self::assertSame(1, $this->rows('audit_logs', [
                'action' => 'gamelink.link_confirmed',
                'entity_id' => (string) $claim->id,
            ]));
            self::assertStringContainsString('us-link-result', ProfileLinkBlock::render($owner));

            $this->assertApiError('link_code_invalid', static fn() => $claims->claim(
                $identity,
                'Notch',
                $code,
                $server,
            ));
            $this->assertApiError('link_code_invalid', static fn() => $claims->reject($owner, $claim->id));
        } finally {
            $this->unlink($identity);
            db()->delete('player_merges', ['loser_id' => $gamePlayer->id ?? 0])->run();
            $this->unlink(new IdentityRef('user', (string) $owner->id));
            $this->cleanup();
        }
    }

    public function test_a_confirmed_link_is_announced_once_after_the_commit_and_a_merge_stays_a_merge(): void
    {
        $this->boot();
        $accounts = app(LinkAccounts::class);
        $claims = app(LinkClaims::class);
        $players = app(PlayerService::class);
        $owner = $this->user(0);
        $stranger = $this->user(0);
        $merging = $this->user(0);
        $identity = $this->identity();
        $played = $this->identity();
        $server = $this->server();
        $heard = [];
        events()->addListener(PlayerLinked::NAME, static function (PlayerLinked $e) use (&$heard): void {
            $heard[] = [
                $e->playerId,
                $e->userId,
                $e->identityType,
                db()->getDriver()->getTransactionLevel(),
            ];
        });
        $merged = 0;
        events()->addListener(PlayerMerged::NAME, static function () use (&$merged): void {
            $merged++;
        });

        try {
            $account = $players->findOrCreate(new IdentityRef('user', (string) $owner->id), 'Owner');
            $claim = $claims->claim($identity, 'Notch', $accounts->issueCode($owner)->code, $server);
            $this->assertApiError('link_code_invalid', static fn() => $claims->confirm($stranger, $claim->id));
            self::assertSame([], $heard, 'a refused confirmation links nobody');

            $claims->confirm($owner, $claim->id);
            $claims->confirm($owner, $claim->id);
            self::assertCount(1, $heard, 'confirming twice announces once');
            self::assertSame([$account?->id, $owner->id, 'minecraft', 0], $heard[0], 'heard outside the transaction');
            self::assertSame($owner->id, $accounts->userFor($identity)?->id);

            // The player already existed in game: that is a merge, heard as PlayerMerged alone.
            $gamePlayer = $players->findOrCreate($played, 'Steve');
            $players->findOrCreate(new IdentityRef('user', (string) $merging->id), 'Merging');
            $claims->confirm(
                $merging,
                $claims->claim($played, 'Steve', $accounts->issueCode($merging)->code, $server)->id,
            );
            self::assertSame(1, $merged);
            self::assertCount(1, $heard);
            self::assertTrue(WebhookEvents::isValid(WebhookEvents::PLAYER_LINKED));
        } finally {
            $this->unlink($identity);
            $this->unlink($played);
            db()->delete('player_merges', ['loser_id' => $gamePlayer->id ?? 0])->run();
            $this->unlink(new IdentityRef('user', (string) $owner->id));
            $this->unlink(new IdentityRef('user', (string) $merging->id));
            $this->cleanup();
        }
    }

    public function test_reject_expiry_conflict_and_attempt_limit(): void
    {
        $this->boot();
        $accounts = app(LinkAccounts::class);
        $claims = app(LinkClaims::class);
        $owner = $this->user(0);
        $other = $this->user(0);
        $identity = $this->identity();
        $mine = $this->identity();

        try {
            // Reject: the claim dies, nothing is linked, the code is spent.
            $code = $accounts->issueCode($owner)->code;
            $claim = $claims->claim($identity, 'P', $code);
            $claims->reject($owner, $claim->id);
            $claims->reject($owner, $claim->id); // idempotent
            self::assertNull($accounts->userFor($identity));
            self::assertNull($claims->pendingFor($owner));
            self::assertStringNotContainsString('us-link-result', ProfileLinkBlock::render($owner));
            self::assertSame(1, $this->rows('audit_logs', [
                'action' => 'gamelink.link_rejected',
                'entity_id' => (string) $claim->id,
            ]));
            $this->assertApiError('link_code_invalid', static fn() => $claims->confirm($owner, $claim->id));
            $this->assertApiError('link_code_invalid', static fn() => $claims->claim($identity, 'P', $code));

            // Expired code, and a claim that outlived its TTL.
            $expired = $accounts->issueCode($owner);
            $this->expire($expired->id);
            $this->assertApiError('link_code_invalid', static fn() => $claims->claim($identity, 'P', $expired->code));
            $late = $claims->claim($identity, 'P', $accounts->issueCode($owner)->code);
            $this->expire($late->id);
            self::assertNull($claims->pendingFor($owner));
            $this->assertApiError('link_code_invalid', static fn() => $claims->confirm($owner, $late->id));

            // Identity on another account: the game hears already_linked, the owner can only dismiss.
            $claims->confirm($other, $claims->claim($mine, 'Me', $accounts->issueCode($other)->code)->id);
            $foreign = $accounts->issueCode($owner)->code;
            $this->assertApiError('already_linked', static fn() => $claims->claim($mine, 'Me', $foreign));
            $conflict = $claims->pendingFor($owner);
            self::assertTrue($conflict?->conflict);
            $this->assertApiError('link_code_invalid', static fn() => $claims->confirm($owner, $conflict->id));
            $claims->reject($owner, $conflict->id);
            self::assertSame($other->id, $accounts->userFor($mine)?->id);

            // Already on this account: the code is spent at once, nothing to confirm.
            self::assertNotNull($claims->claim($mine, 'Me', $accounts->issueCode($other)->code)->usedAt);

            // Guessing codes is limited per identity.
            $guess = $this->identity();
            for ($i = 0; $i < 5; $i++) {
                $this->assertApiError('link_code_invalid', static fn() => $claims->claim($guess, 'G', 'ZZZZZZZZ'));
            }
            $this->assertApiError('too_many_requests', static fn() => $claims->claim($guess, 'G', 'ZZZZZZZZ'));
        } finally {
            $this->unlink($identity);
            $this->unlink($mine);
            $this->cleanup();
        }
    }

    public function test_charge_debits_once_refuses_overdraft_and_blocked_accounts(): void
    {
        $this->boot();
        $server = $this->server();
        $user = $this->user(50);
        $wallet = app(LinkWallet::class);

        try {
            $result = $wallet->charge($user, 20.5, 'Case', 'ref-1', $server);
            self::assertSame(29.5, $result['balance']);
            self::assertSame(29.5, $this->balance($user->id));

            $this->assertApiError('insufficient_funds', static fn() => $wallet->charge(
                $user,
                30,
                'Case',
                'ref-2',
                $server,
            ));
            self::assertSame(29.5, $this->balance($user->id));

            $this->block($user);
            $this->assertApiError('purchases_blocked', static fn() => $wallet->charge(
                $user,
                1,
                'Case',
                'ref-3',
                $server,
            ));
            self::assertSame(29.5, $this->balance($user->id));

            self::assertSame(1, db()->select()->from('balance_histories')->where('user_id', $user->id)->count());
        } finally {
            $this->cleanup();
        }
    }

    public function test_menu_merges_contributors_and_dispatch_validates_items(): void
    {
        $this->boot();
        $server = $this->server();
        $user = $this->user(100);
        $identity = new IdentityRef('minecraft', 'bbbbbbbb-0000-0000-0000-' . substr(bin2hex(random_bytes(6)), 0, 12));
        app(LinkAccounts::class)->link($user, $identity, 'Buyer');
        app(SurfaceRegistry::class)->add(SurfaceKeys::LINK_MENU_CONTRIBUTOR, new GameLinkTestMenuContributor());

        try {
            $user = User::findByPK($user->id);
            $context = new MenuContext($server, $identity, $user, 'Buyer', 'en', 'minecraft', ['max_title_len' => 16]);
            $menu = app(LinkMenuService::class);
            $root = $menu->render($context);

            $ids = array_column($root['items'], 'id');
            self::assertContains('core.profile', $ids);
            self::assertContains('test.shop', $ids);
            self::assertNotContains('core.link', $ids, 'linked players do not see the link page');
            $settings = $root['items'][array_search('core.settings', $ids, true)];
            self::assertSame(['test.toggle'], array_column($settings['items'], 'id'), 'parent=core.settings nests');
            $shop = $root['items'][array_search('test.shop', $ids, true)];
            self::assertSame('Shop description', $shop['items'][0]['label'], 'description degrades to an info line');
            $buy = $shop['items'][1];
            self::assertSame(['type' => 'charge_and_deliver'], $buy['action'], 'server-side action fields never leave');
            self::assertSame('VIP for… [10 FC]', $buy['label_short'], 'max_title_len 16, price kept');
            self::assertArrayNotHasKey('image', $shop);

            $this->assertApiError('unknown_menu_item', static fn() => $menu->dispatch($context, 'forged', []));
            $this->assertApiError('menu_item_disabled', static fn() => $menu->dispatch($context, 'test.locked', []));
            self::assertSame('confirm', $menu->dispatch($context, 'test.reset', [])['result']);
            self::assertSame('ok', $menu->dispatch($context, 'test.reset', ['confirmed' => true])['result']);

            $first = $menu->dispatch($context, 'test.buy', ['request_id' => 'r1']);
            $again = $menu->dispatch($context, 'test.buy', ['request_id' => 'r1']);
            self::assertSame('ok', $first['result']);
            self::assertSame($first, $again);
            self::assertSame(90.0, $this->balance($user->id), 'same request_id charges once');
            $replayKey = static fn(string $request): string => 'link.menu.req.'
            . hash('sha256', implode('|', [
                $server->id,
                $user->id,
                $identity->type,
                $identity->value,
                'test.buy',
                $request,
            ]));
            cache()->delete($replayKey('r1'));
            self::assertSame('ok', $menu->dispatch($context, 'test.buy', ['request_id' => 'r1'])['result']);
            self::assertSame(
                90.0,
                $this->balance($user->id),
                'a repeat after the cached answer is gone charges nothing',
            );
            self::assertSame(
                1,
                db()
                    ->select()
                    ->from('command_deliveries')
                    ->where('server_id', $server->id)
                    ->where('command', 'give {player} vip')
                    ->count(),
            );

            $inFlight = \Flute\Core\Resilience\Locks::acquire($replayKey('r2') . '.lock', 30);
            self::assertNotNull($inFlight);
            try {
                $this->assertApiError('idempotency_conflict', static fn() => $menu->dispatch($context, 'test.buy', [
                    'request_id' => 'r2',
                ]));
            } finally {
                $inFlight->release();
            }
            self::assertSame(90.0, $this->balance($user->id), 'a repost while the first runs charges nothing');

            self::assertTrue($menu->dispatch($context, 'test.toggle', ['value' => true])['refresh']);
        } finally {
            db()->delete('balance_purchases')->where('user_id', $user->id)->run();
            $this->unlink($identity);
            $this->cleanup();
        }
    }

    public function test_admin_overrides_order_hide_until_scope_and_kill_switch(): void
    {
        $this->boot();
        $server = $this->server();
        $other = new Server();
        $other->name = 'PHPUnit Link other';
        $other->ip = '127.0.0.1';
        $other->port = 27015;
        $other->mod = 'cs2';
        $other->saveOrFail();
        $overrides = app(MenuOverrides::class);
        // Only the core's items: installed modules add items of their own to the menu.
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::LINK_MENU_CONTRIBUTOR, CoreMenuContributor::class, -100);
        $menu = new LinkMenuService($surfaces, app(CommandDeliveryQueue::class), app(LinkWallet::class), $overrides);
        $ids = static fn(array $root): array => array_column($root['items'], 'id');
        // Overrides are site-wide: the site's own are put back afterwards.
        $saved = db()->select()->from('link_menu_overrides')->fetchAll();
        $ctx = static fn(Server $s): MenuContext => new MenuContext(
            $s,
            new IdentityRef('steam', '76561197960265729'),
            null,
            'P',
            'en',
        );

        try {
            db()->delete('link_menu_overrides', [])->run();
            self::assertSame(['core.profile', 'core.link', 'core.settings'], $ids($menu->render($ctx($server))));

            $version = $menu->version();
            $overrides->saveOrder(null, [['id' => 'core.settings'], ['id' => 'core.profile']]);
            self::assertNotSame($version, $menu->version(), 'saving bumps menu_version');
            self::assertSame(
                ['core.settings', 'core.profile', 'core.link'],
                $ids($menu->render($ctx($server))),
                'positioned first, new items after in contributor order',
            );

            $overrides->save('core.link', null, ['hidden_until' => new DateTimeImmutable('+1 hour')]);
            self::assertNotContains('core.link', $ids($menu->render($ctx($server))));
            $this->assertApiError('unknown_menu_item', static fn() => $menu->dispatch(
                $ctx($server),
                'core.link.step1',
                [],
            ));
            $overrides->save('core.link', null, ['hidden_until' => new DateTimeImmutable('-1 minute')]);
            self::assertContains(
                'core.link',
                $ids($menu->render($ctx($server))),
                'hidden_until expired → visible again',
            );

            $overrides->save('core.profile', $server->id, ['hidden' => true]);
            $overrides->save('core.settings', $server->id, ['label' => 'Options', 'locale' => 'en']);
            $mine = $menu->render($ctx($server));
            self::assertNotContains('core.profile', $ids($mine));
            self::assertSame('Options', $mine['items'][0]['label'], 'server label, global position kept');
            self::assertContains('core.profile', $ids($menu->render($ctx($other))), 'other server unaffected');

            $admin = $menu->tree($ctx($server), withHidden: true);
            self::assertTrue($admin['items'][array_search('core.profile', $ids($admin), true)]['_hidden']);

            $overrides->reset(null, $server->id);
            self::assertContains('core.profile', $ids($menu->render($ctx($server))));

            $overrides->save('core.link', null, ['hidden' => true]);
            $overrides->save('core.link', $server->id, ['label' => 'Link', 'locale' => 'en']);
            self::assertNotContains(
                'core.link',
                $ids($menu->render($ctx($server))),
                'unset server flag follows global',
            );
            $overrides->save('core.link', $server->id, ['hidden' => false]);
            self::assertContains('core.link', $ids($menu->render($ctx($server))), 'server row shows it here');
            self::assertNotContains('core.link', $ids($menu->render($ctx($other))), 'still hidden elsewhere');
            $overrides->reset(null, $server->id);
            $overrides->reset('core.link', null);

            self::assertTrue($overrides->enabled($server));
            config()->set('gamelink.menu_enabled', false);
            self::assertFalse($overrides->enabled($server));
            $server->setSettings([MenuOverrides::SERVER_SETTING => 'on']);
            self::assertTrue($overrides->enabled($server), 'server on beats global off');
            $server->setSettings([MenuOverrides::SERVER_SETTING => 'off']);
            config()->set('gamelink.menu_enabled', true);
            self::assertFalse($overrides->enabled($server));
        } finally {
            db()->delete('link_menu_overrides', [])->run();
            foreach ($saved as $row) {
                db()->insert('link_menu_overrides')->values($row)->run();
            }
            $other->delete();
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    private function server(): Server
    {
        $server = new Server();
        $server->name = 'PHPUnit Link ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 25565;
        $server->mod = 'minecraft';
        $server->saveOrFail();

        return $this->server = $server;
    }

    private function user(float $balance): User
    {
        $user = new User();
        $user->name = 'PHPUnit Link';
        $user->email = 'phpunit_link_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $balance;
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    private function block(User $user): void
    {
        $tx = 'phpunit-link-' . bin2hex(random_bytes(4));
        db()
            ->insert('payment_invoices')
            ->values([
                'gateway' => 'phpunit',
                'transaction_id' => $tx,
                'amount' => 1,
                'original_amount' => 1,
                'is_paid' => 1,
                'paid_at' => new DateTimeImmutable(),
                'user_id' => $user->id,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $invoiceId = db()->select('id')->from('payment_invoices')->where('transaction_id', $tx)->run()->fetchColumn();
        db()
            ->insert('payment_chargebacks')
            ->values([
                'user_id' => $user->id,
                'invoice_id' => (int) $invoiceId,
                'amount' => 1,
                'reason' => 'phpunit',
                'status' => 'open',
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    private function assertApiError(string $code, callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected ApiException ' . $code);
        } catch (ApiException $e) {
            self::assertSame($code, $e->errorCode);
        }
    }

    /** @return list<list<int>> */
    private function race(string $serverId, string $signature = ''): array
    {
        $startAt = (string) ( microtime(true) + 1.5 );
        $worker = __DIR__ . '/Fixtures/gamelink-claim-worker.php';
        $procs = [];
        $pipes = [];

        foreach ([0, 1] as $i) {
            $procs[$i] = proc_open(
                [PHP_BINARY, $worker, $startAt, $serverId, $signature],
                [
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes[$i],
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $raw = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            $decoded = json_decode($raw, true);
            self::assertIsArray($decoded, 'worker failed: ' . $raw . ' ' . $err);
            $out[$i] = $decoded;
        }

        return $out;
    }

    private function identity(): IdentityRef
    {
        return new IdentityRef('minecraft', 'aaaaaaaa-0000-4000-8000-' . bin2hex(random_bytes(6)));
    }

    private function expire(int $codeId): void
    {
        db()->update('link_codes', ['expires_at' => new DateTimeImmutable('-1 minute')], ['id' => $codeId])->run();
    }

    /** @param array<string, mixed> $where */
    private function rows(string $table, array $where): int
    {
        return db()->select()->from($table)->where($where)->count();
    }

    private function unlink(IdentityRef $identity): void
    {
        $row = db()
            ->select('player_id')
            ->from('player_identities')
            ->where('external_ref', $identity->value)
            ->run()
            ->fetch();
        if (is_array($row)) {
            db()->delete('player_identities', ['player_id' => $row['player_id']])->run();
            db()->delete('players', ['id' => $row['player_id']])->run();
        }
    }

    private function cleanup(): void
    {
        $db = db();
        if ($this->server !== null) {
            $db->delete('command_deliveries', ['server_id' => $this->server->id])->run();
            PresenceRows::purge($this->server->id);
            $db->delete('servers', ['id' => $this->server->id])->run();
        }

        foreach ($this->users as $id) {
            $db->delete('payment_chargebacks', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('link_codes', ['user_id' => $id])->run();
            $db->delete('audit_logs', ['actor_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
    }
}
