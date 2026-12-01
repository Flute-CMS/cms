<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Events\GameLinkEventReceived;
use Flute\Core\Api\GameLink\LinkEvents;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Api\Http\Middleware\LinkServerMiddleware;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Events\MatchRoundEnded;
use Flute\Core\Players\Events\PlayerKilled;
use Flute\Core\Players\Events\PlayerSanctionReported;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PresenceRows;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Plugin events against a real database: normalized, taken once per id, announced in order with their players bound in one lookup.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameLinkEventsIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $servers = [];

    /** @var list<string> */
    private array $heard = [];

    /** @var list<object> */
    private array $typed = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            PresenceRows::purge($id);
            db()->delete('servers', ['id' => $id])->run();
            cache()->delete(CacheKeys::linkServer($id));
        }

        parent::tearDown();
    }

    public function test_a_sanction_issued_on_the_server_is_announced_with_its_ref(): void
    {
        [$server] = $this->server();
        $player = self::steam(11);
        $admin = self::steam(12);
        $this->sync($server, [$player, $admin]);
        $heard = [];
        events()->addListener(PlayerSanctionReported::NAME, static function (PlayerSanctionReported $e) use (
            &$heard,
        ): void {
            $heard[] = $e;
        });

        $id = bin2hex(random_bytes(6));
        $batch = [
            [
                'type' => 'ban.issued',
                'id' => $id . 'a',
                'identity' => 'steam:' . $player,
                'data' => ['reason' => 'cheats', 'minutes' => 10, 'admin' => $admin, 'source' => 'simpleadmin'],
            ],
            ['type' => 'comms.lifted', 'id' => $id . 'b', 'identity' => 'steam:' . $player, 'data' => ['ref' => 's-7']],
            ['type' => 'ban.issued', 'id' => $id . 'a', 'identity' => 'steam:' . $player],
            ['type' => 'ban.issued', 'id' => $id . 'c'],
        ];

        $result = app(LinkEvents::class)->receive($server, $batch);

        self::assertSame(3, $result['accepted']);
        self::assertSame(1, $result['duplicates']);
        self::assertCount(2, $heard, 'a sanction without a player has no typed twin');
        [$ban, $lift] = $heard;
        self::assertSame(['ban', false, 'cheats', 600, null, 'simpleadmin'], [
            $ban->kind,
            $ban->lifted,
            $ban->reason,
            $ban->duration,
            $ban->ref,
            $ban->source,
        ]);
        self::assertSame($admin, $ban->admin?->value);
        self::assertNotNull($ban->playerId);
        self::assertNotNull($ban->adminPlayerId);
        self::assertSame(['all', true, 's-7', $id . 'b'], [$lift->kind, $lift->lifted, $lift->ref, $lift->eventId]);
    }

    public function test_events_are_normalized_taken_once_and_announced_in_order(): void
    {
        [$server] = $this->server();
        $this->listen();
        $victim = self::steam(1);
        $attacker = self::steam(2);
        $this->sync($server, [$victim, $attacker]);
        $players = app(PlayerService::class);
        $victimId = $players->resolvePlayer(new IdentityRef('steam', $victim))?->id;
        $attackerId = $players->resolvePlayer(new IdentityRef('steam', $attacker))?->id;
        self::assertNotNull($victimId);

        $id = bin2hex(random_bytes(6));
        $batch = [
            [
                'type' => 'player.death',
                'id' => $id . 'a',
                'identity' => 'steam:' . $victim,
                'data' => ['killer' => $attacker, 'weapon' => 'awp', 'headshot' => 1, 'match_id' => 'm1'],
            ],
            ['type' => 'round.end', 'id' => $id . 'b', 'data' => ['winner' => 'ct', 'scores' => ['ct' => 3, 't' => 1]]],
            ['type' => 'player.death', 'id' => $id . 'a', 'identity' => 'steam:' . $victim],
            'garbage',
            ['type' => ''],
            ['type' => 'vote', 'id' => str_repeat('x', 65)],
            ['type' => 'vote', 'id' => ['array']],
            ['type' => 'blob', 'data' => ['x' => str_repeat('a', 20000)]],
            [
                'type' => 'myplugin.event',
                'identity' => ['type' => 'steam', 'value' => ['nested']],
                'data' => 'not-an-array',
            ],
        ];

        $result = app(LinkEvents::class)->receive($server, $batch);

        self::assertSame(3, $result['accepted']);
        self::assertSame(1, $result['duplicates'], 'the same id twice in one batch is one event');
        self::assertSame(
            [[3, 'malformed'], [4, 'invalid_type'], [5, 'invalid_id'], [6, 'invalid_id'], [7, 'data_too_large']],
            array_map(static fn(array $r): array => [$r['index'], $r['reason']], $result['rejected']),
        );
        self::assertSame(
            ['raw:player.death', 'killed', 'raw:round.end', 'round', 'raw:myplugin.event'],
            $this->heard,
            'batch order; the raw event first, its typed twin right after',
        );

        $killed = $this->typed[0];
        self::assertInstanceOf(PlayerKilled::class, $killed);
        self::assertSame($server->id, $killed->serverId);
        self::assertSame($victim, $killed->victim->value);
        self::assertSame($attacker, $killed->attacker?->value);
        self::assertSame('awp', $killed->weapon);
        self::assertTrue($killed->headshot);
        self::assertSame('m1', $killed->matchId);
        self::assertSame($victimId, $killed->victimPlayerId);
        self::assertSame($attackerId, $killed->attackerPlayerId);
        self::assertNull($killed->assisterPlayerId);

        $round = $this->typed[1];
        self::assertInstanceOf(MatchRoundEnded::class, $round);
        self::assertSame('ct', $round->winner);
        self::assertSame(['ct' => 3, 't' => 1], $round->scores);

        // The plugin did not get the answer and sends the batch again.
        $this->heard = [];
        $again = app(LinkEvents::class)->receive($server, array_slice($batch, 0, 2));
        self::assertSame(['accepted' => 0, 'duplicates' => 2, 'rejected' => []], $again);
        self::assertSame([], $this->heard);

        // An id is the server's own: another server may use the same one.
        [$other] = $this->server();
        self::assertSame(1, app(LinkEvents::class)->receive($other, [$batch[1]])['accepted']);

        // Without an id nothing is deduplicated, as before.
        $anonymous = [['type' => 'vote'], ['type' => 'vote']];
        self::assertSame(2, app(LinkEvents::class)->receive($server, $anonymous)['accepted']);
    }

    public function test_a_batch_over_the_limit_is_refused_whole(): void
    {
        [$server] = $this->server();
        $this->listen();
        $batch = array_fill(0, LinkEvents::MAX_BATCH + 1, ['type' => 'vote']);

        foreach ([
            static fn() => app(LinkEvents::class)->receive($server, $batch),
            static fn() => app(LinkSyncService::class)->sync($server, ['players' => [], 'events' => $batch]),
        ] as $send) {
            try {
                $send();
                self::fail('an oversized batch was taken');
            } catch (ApiException $e) {
                self::assertSame('bad_request', $e->errorCode);
                self::assertSame(400, $e->httpStatus);
                self::assertStringContainsString((string) LinkEvents::MAX_BATCH, $e->getMessage());
            }
        }

        self::assertSame([], $this->heard);
        self::assertNull(LinkLiveState::get($server->id), 'the refused sync changed nothing');
        self::assertSame(
            LinkEvents::MAX_BATCH,
            app(LinkEvents::class)->receive($server, array_slice($batch, 1))['accepted'],
        );
    }

    public function test_binding_players_costs_the_same_for_one_event_and_for_a_full_batch(): void
    {
        [$server] = $this->server();
        $roster = array_map(self::steam(...), range(100, 199));
        $this->sync($server, $roster);

        $deaths = static fn(int $count): array => array_map(
            static fn(int $i): array => [
                'type' => 'player.death',
                'id' => bin2hex(random_bytes(8)),
                'identity' => 'steam:' . $roster[$i],
                'data' => ['attacker' => $roster[$i + 50], 'assister' => 'steam:' . $roster[( $i + 1 ) % 50]],
            ],
            range(0, $count - 1),
        );

        $bound = 0;
        events()->addListener(PlayerKilled::NAME, static function (PlayerKilled $e) use (&$bound): void {
            $bound += (int) isset($e->victimPlayerId, $e->attackerPlayerId, $e->assisterPlayerId);
        });

        $one = $this->queries(static fn() => app(LinkEvents::class)->receive($server, $deaths(1)));
        $fifty = $this->queries(static fn() => app(LinkEvents::class)->receive($server, $deaths(50)));

        self::assertSame(51, $bound, 'every victim, attacker and assister was bound');
        self::assertCount(count($one), $fifty, implode("\n", $fifty));
        self::assertLessThanOrEqual(3, count($fifty));
    }

    public function test_sync_keeps_the_match_and_the_scoreboard(): void
    {
        [$server] = $this->server();
        $out = app(LinkSyncService::class)->sync($server, [
            'players' => [[
                'identity' => ['type' => 'steam', 'value' => self::steam(7)],
                'name' => 'Seven',
                'stats' => ['kills' => 3, 'score' => 12, 'connected_seconds' => 95, 'team' => 'ct'],
                'extra' => ['flutecs2' => ['blob' => str_repeat('x', 4000)]],
            ]],
            'match' => [
                'id' => 'm-42',
                'map' => 'de_mirage',
                'started_at' => '2026-10-09T12:00:00Z',
                'round' => 14,
                'teams' => [['key' => 'ct', 'name' => 'CT', 'score' => 8], ['key' => 't', 'score' => 5], 'junk'],
                'unknown' => ['dropped'],
            ],
            'events' => [['type' => 'match.start', 'data' => ['match_id' => 'm-42']], 17],
        ]);

        self::assertSame(1, $out['events']['accepted']);
        self::assertSame([['index' => 1, 'reason' => 'malformed']], $out['events']['rejected']);
        self::assertSame(
            [
                'id' => 'm-42',
                'map' => 'de_mirage',
                'started_at' => '2026-10-09T12:00:00Z',
                'round' => 14,
                'teams' => [
                    ['key' => 'ct', 'name' => 'CT', 'score' => 8],
                    ['key' => 't', 'name' => 't', 'score' => 5],
                ],
            ],
            LinkLiveState::match($server->id),
        );

        $state = LinkLiveState::get($server->id);
        self::assertSame([], $state['players'][0]['extra'], 'an oversized extra is dropped whole');
        $row = LinkLiveState::queryResult($server->id)?->playersData[0];
        self::assertSame(12, $row['score']);
        self::assertSame(95.0, $row['time']);

        app(LinkSyncService::class)->sync($server, ['full' => false]);
        self::assertSame(
            'm-42',
            LinkLiveState::get($server->id)['match']['id'] ?? null,
            'a partial sync keeps the match',
        );

        app(LinkSyncService::class)->sync($server, ['players' => [], 'match' => ['map' => 'no id']]);
        self::assertNull(LinkLiveState::match($server->id));
    }

    public function test_join_and_quit_events_move_the_session_and_the_roster_stays_the_truth(): void
    {
        [$server] = $this->server();
        $events = app(LinkEvents::class);
        $steam = self::steam(300);
        $join = ['type' => 'player.join', 'identity' => 'steam:' . $steam, 'name' => 'Early'];
        $quit = ['type' => 'player.quit', 'identity' => 'steam:' . $steam, 'data' => ['duration' => 5]];

        $events->receive($server, [$quit]);
        self::assertSame([], $this->sessions($server), 'a quit without a session invents nothing');

        $events->receive($server, [$join, $join]);
        self::assertCount(1, $this->sessions($server), 'a repeated join is one session');
        self::assertNull($this->sessions($server)[0]['ended_at']);

        $this->sync($server, [$steam]);
        self::assertCount(1, $this->sessions($server), 'the roster finds the session the event opened');

        $events->receive($server, [$quit]);
        self::assertNotNull($this->sessions($server)[0]['ended_at']);

        // Stale, burst and same-request-roster events are left to the roster.
        $events->receive($server, [['at' => time() - 3600] + $join]);
        $events->receive($server, array_map(
            static fn(int $i): array => ['type' => 'player.join', 'identity' => 'steam:' . self::steam(400 + $i)],
            range(1, 11),
        ));
        self::assertCount(1, $this->sessions($server));

        app(LinkSyncService::class)->sync($server, ['players' => [], 'events' => [$join]]);
        self::assertCount(1, $this->sessions($server), 'the roster of the same sync already said nobody is here');
    }

    public function test_the_guard_names_the_server_by_its_key_and_its_signature(): void
    {
        [$server, $token] = $this->server();
        $guard = app(LinkGuard::class);

        $valid = $this->request($token);
        self::assertSame($server->id, $guard->server($valid)->id);
        self::assertSame('invalid_signature', $this->refusal(static fn() => $guard->server($valid)), 'replay');

        $bearer = FluteRequest::create('/api/v1/link/events', 'POST', content: '{}');
        $bearer->headers->set('Authorization', 'Bearer ' . $token);
        self::assertSame(
            'unauthorized',
            $this->refusal(static fn() => $guard->server($bearer)),
            'the token is no credential',
        );
        self::assertSame(
            'unauthorized',
            $this->refusal(fn() => $guard->server($this->request('flute_srv_' . str_repeat('0', 48)))),
            'unknown key',
        );
        $malformed = $this->request($token);
        $malformed->headers->set(LinkSignature::HEADER_KEY, 'not-hex');
        self::assertSame('unauthorized', $this->refusal(static fn() => $guard->server($malformed)));

        self::assertSame(
            'invalid_signature',
            $this->refusal(fn() => $guard->server($this->request($token, signKey: hash('sha256', 'other')))),
            'wrong key',
        );
        self::assertSame(
            'invalid_signature',
            $this->refusal(fn() => $guard->server($this->request($token, signedNonce: 'other-nonce-0123456'))),
            'a nonce moved from another request',
        );
        self::assertSame(
            'invalid_signature',
            $this->refusal(fn() => $guard->server($this->request($token, ts: (string) ( ( time() - 120 ) * 1000 )))),
            'stale',
        );
        foreach ([LinkSignature::HEADER_SIGNATURE, LinkSignature::HEADER_NONCE] as $header) {
            $missing = $this->request($token);
            $missing->headers->remove($header);
            self::assertSame('invalid_signature', $this->refusal(static fn() => $guard->server($missing)), $header);
        }

        // The middleware answers a plugin in the API envelope and hands the server to the route.
        $middleware = new LinkServerMiddleware();
        $denied = $middleware->handle(
            $this->request($token, signKey: hash('sha256', 'other')),
            static fn() => self::fail('reached the route'),
        );
        self::assertInstanceOf(JsonResponse::class, $denied);
        self::assertSame(401, $denied->getStatusCode());
        $sealed = json_decode((string) $denied->getContent(), true);
        self::assertSame(
            'invalid_signature',
            json_decode($sealed['signed'], true)['errors'][0]['code'],
            'a refusal is signed too',
        );
        $request = $this->request($token);
        $middleware->handle($request, static fn() => new JsonResponse([]));
        self::assertSame($server->id, $request->attributes->get(LinkGuard::ATTRIBUTE)?->id);

        $server = Server::findByPK($server->id);
        $server->enabled = false;
        $server->saveOrFail();
        $this->forgetEntities();
        self::assertSame(
            'unauthorized',
            $this->refusal(fn() => $guard->server($this->request($token))),
            'switched off',
        );

        $server = Server::findByPK($server->id);
        $server->enabled = true;
        $server->saveOrFail();
        app(ServerConnectTokenService::class)->revoke($server);
        $this->forgetEntities();
        self::assertSame('unauthorized', $this->refusal(fn() => $guard->server($this->request($token))), 'revoked');
    }

    public function test_a_feed_key_opens_one_purpose_of_one_server_for_reading(): void
    {
        [$server] = $this->server();
        [$other] = $this->server();
        $tokens = app(ServerConnectTokenService::class);
        $guard = app(LinkGuard::class);
        $key = $tokens->feedKey($server, 'example.admins');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        self::assertNotSame($key, $tokens->feedKey($other, 'example.admins'));
        self::assertNotSame($key, $tokens->feedKey($server, 'example.vips'));
        self::assertSame($server->id, $guard->feed($this->feed($key), 'example.admins')->id);

        self::assertSame('unauthorized', $this->refusal(fn() => $guard->feed($this->feed($key), 'example.vips')));
        self::assertSame('unauthorized', $this->refusal(fn() => $guard->feed(
            $this->feed($key, 'POST'),
            'example.admins',
        )));
        self::assertSame('unauthorized', $this->refusal(fn() => $guard->feed($this->feed('nope'), 'example.admins')));
        self::assertSame(
            'unauthorized',
            $this->refusal(fn() => $guard->server($this->request($key))),
            'a feed key is not a token',
        );

        $tokens->reset($server);
        $this->forgetEntities();
        self::assertSame(
            'unauthorized',
            $this->refusal(fn() => $guard->feed($this->feed($key), 'example.admins')),
            'a token reset kills the key',
        );

        $other = Server::findByPK($other->id);
        $tokens->revoke($other);
        $this->expectException(InvalidArgumentException::class);
        $tokens->feedKey($other, 'example.admins');
    }

    /** @return array{Server, string} the server and its plain token */
    private function server(): array
    {
        if (!isset($this->app)) {
            $this->app = $this->bootApp();
            $this->app->get(DatabaseConnection::class)->getOrm();
        }

        $server = new Server();
        $server->name = 'PHPUnit Events ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = 'minecraft';
        $server->saveOrFail();
        $this->servers[] = $server->id;
        cache()->delete(CacheKeys::linkServer($server->id));

        return [$server, app(ServerConnectTokenService::class)->reset($server)];
    }

    private \Flute\Core\App $app;

    private function forgetEntities(): void
    {
        $this->app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();
    }

    private static function steam(int $n): string
    {
        return (string) ( 76561198000000000 + $n );
    }

    /** @param list<string> $steamIds */
    private function sync(Server $server, array $steamIds): void
    {
        app(LinkSyncService::class)->sync($server, ['players' => array_map(static fn(string $id): array => [
            'identity' => ['type' => 'steam', 'value' => $id],
            'name' => 'P' . $id,
        ], $steamIds)]);
    }

    private function listen(): void
    {
        events()->addListener(GameLinkEventReceived::NAME, function (GameLinkEventReceived $e): void {
            $this->heard[] = 'raw:' . $e->type;
        });
        events()->addListener(PlayerKilled::NAME, function (PlayerKilled $e): void {
            $this->heard[] = 'killed';
            $this->typed[] = $e;
        });
        events()->addListener(MatchRoundEnded::NAME, function (MatchRoundEnded $e): void {
            $this->heard[] = 'round';
            $this->typed[] = $e;
        });
    }

    /** Signed the way a plugin signs: by the token's key id, with a fresh nonce. */
    private function request(
        string $token,
        ?string $signKey = null,
        ?string $ts = null,
        ?string $signedNonce = null,
    ): FluteRequest {
        $key = LinkSignature::keyFromToken($token);
        $ts ??= (string) (int) floor(microtime(true) * 1000);
        $nonce = bin2hex(random_bytes(16));
        $request = FluteRequest::create('/api/v1/link/events', 'POST', content: '{}');
        $request->headers->add([
            LinkSignature::HEADER_KEY => LinkSignature::keyId($key),
            LinkSignature::HEADER_TIMESTAMP => $ts,
            LinkSignature::HEADER_NONCE => $nonce,
            LinkSignature::HEADER_SIGNATURE => LinkSignature::sign(
                $signKey ?? $key,
                $ts,
                'POST',
                '/api/v1/link/events',
                '{}',
                $signedNonce ?? $nonce,
            ),
        ]);

        return $request;
    }

    private function feed(string $key, string $method = 'GET'): FluteRequest
    {
        $request = FluteRequest::create('/api/v1/link/feeds/' . $key . '/admins.cfg', $method);
        $request->attributes->set(LinkGuard::FEED_PARAMETER, $key);

        return $request;
    }

    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ApiException $e) {
            return $e->errorCode;
        }

        self::fail('the guard let the request through');
    }

    /** @return array<array<string, mixed>> */
    private function sessions(Server $server): array
    {
        return db()
            ->select()
            ->from('player_sessions')
            ->where('server_id', $server->id)
            ->orderBy('id')
            ->run()
            ->fetchAll();
    }

    /** @return list<string> */
    private function queries(callable $work): array
    {
        $logger = new class() extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if (preg_match('/^(SELECT|INSERT|UPDATE|DELETE) /', (string) $message) === 1) {
                    $this->queries[] = (string) $message;
                }
            }
        };

        $driver = db()->getDriver();
        self::assertInstanceOf(\Psr\Log\LoggerAwareInterface::class, $driver);
        $driver->setLogger($logger);
        try {
            $work();
        } finally {
            $driver->setLogger(new \Psr\Log\NullLogger());
        }

        return $logger->queries;
    }
}
