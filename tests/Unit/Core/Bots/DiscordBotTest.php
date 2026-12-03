<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Admin\Packages\Discord\Support\DiscordRoles;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Bots\Discord\DiscordChannel;
use Flute\Core\Bots\Discord\DiscordCommandSync;
use Flute\Core\Bots\Discord\DiscordInteractions;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\FakeOnlineCommand;
use Flute\Tests\Support\Bots\FakePunishCommand;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class DiscordBotTest extends TestCase
{
    private const TOKEN = 'bot-token-that-must-not-leak';

    /** @var list<array{request: \Psr\Http\Message\RequestInterface}> */
    private array $sent = [];

    private DiscordInteractions $interactions;

    private BotCommands $commands;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
        require_once dirname(__DIR__, 3) . '/Support/url_stub.php';
    }

    protected function setUp(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakeOnlineCommand());
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakePunishCommand());
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakePunishCommand('secret', true));

        FakePunishCommand::$calls = [];
        $this->commands = new BotCommands($registry, []);
        $this->interactions = new DiscordInteractions($this->commands);
        $this->sent = [];
    }

    public function test_only_a_request_signed_with_the_applications_key_is_verified(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $key = bin2hex(sodium_crypto_sign_publickey($pair));
        $body = '{"type":1}';
        $signature = bin2hex(sodium_crypto_sign_detached('1790000000' . $body, sodium_crypto_sign_secretkey($pair)));

        self::assertTrue(DiscordInteractions::verify($body, $signature, '1790000000', $key));
        self::assertTrue(DiscordInteractions::verify($body, strtoupper($signature), '1790000000', $key));
        self::assertFalse(DiscordInteractions::verify('{"type":2}', $signature, '1790000000', $key), 'another body');
        self::assertFalse(DiscordInteractions::verify($body, $signature, '1790000001', $key), 'another moment');
        self::assertFalse(DiscordInteractions::verify($body, $signature, '1790000000', ''), 'no key stored');
        self::assertFalse(DiscordInteractions::verify($body, 'not-hex', '1790000000', $key));
        self::assertFalse(DiscordInteractions::verify($body, '', '', $key));

        $other = bin2hex(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        self::assertFalse(DiscordInteractions::verify($body, $signature, '1790000000', $other), 'another application');
    }

    public function test_ping_is_answered_with_pong(): void
    {
        self::assertSame(['type' => 1], $this->interactions->handle(['type' => 1], null));
    }

    public function test_command_is_answered_with_a_components_v2_message(): void
    {
        $response = $this->interactions->handle([
            'type' => 2,
            'guild_id' => '5',
            'member' => ['user' => ['id' => '42']],
            'data' => ['name' => 'online'],
        ], null);

        self::assertSame(4, $response['type']);
        self::assertSame(
            DiscordRenderer::FLAG_COMPONENTS_V2,
            $response['data']['flags'] & DiscordRenderer::FLAG_COMPONENTS_V2,
        );
        self::assertSame(0, $response['data']['flags'] & DiscordRenderer::FLAG_EPHEMERAL);
        self::assertArrayNotHasKey('content', $response['data']);
        self::assertSame(['discord', '42', true], FakeOnlineCommand::$seen);

        $this->interactions->handle(['type' => 2, 'user' => ['id' => '43'], 'data' => ['name' => 'online']], null);
        self::assertSame(['discord', '43', false], FakeOnlineCommand::$seen, 'a direct message is not public');
    }

    public function test_unknown_command_and_a_command_that_needs_an_account_are_refused_privately(): void
    {
        foreach (['nope' => 'bots.errors.unknown', 'secret' => 'bots.errors.not_linked'] as $name => $error) {
            $response = $this->interactions->handle(['type' => 2, 'data' => ['name' => $name]], null);

            self::assertSame(4, $response['type']);
            self::assertSame(
                DiscordRenderer::FLAG_EPHEMERAL,
                $response['data']['flags'] & DiscordRenderer::FLAG_EPHEMERAL,
            );
            self::assertSame($error, stripslashes($response['data']['components'][0]['components'][0]['content']));
        }
        self::assertSame([], FakePunishCommand::$calls);
    }

    public function test_a_button_running_a_command_asks_its_unset_options_and_the_form_runs_it(): void
    {
        $press = ['type' => 3, 'message' => ['id' => '9'], 'user' => ['id' => '42']];
        $run = \Flute\Core\Bots\BotCallback::encode('punish', \Flute\Core\Bots\BotCallback::RUN);

        $modal = $this->interactions->handle($press + ['data' => ['custom_id' => $run]], null);
        self::assertSame(9, $modal['type']);
        self::assertSame([], FakePunishCommand::$calls);
        self::assertSame(
            ['Player', 'reason', 'days'],
            array_column(array_column($modal['data']['components'], 'component'), 'custom_id'),
        );

        $this->interactions->handle([
            'type' => 5,
            'user' => ['id' => '42'],
            'data' => [
                'custom_id' => $modal['data']['custom_id'],
                'components' => [['type' => 18, 'component' => ['custom_id' => 'reason', 'values' => ['cheat']]]],
            ],
        ], null);
        self::assertCount(1, FakePunishCommand::$calls);
    }

    public function test_button_redraws_its_message_and_foreign_button_data_has_expired(): void
    {
        $press = ['type' => 3, 'message' => ['id' => '9'], 'user' => ['id' => '42']];

        $response = $this->interactions->handle($press + ['data' => ['custom_id' => 'b:online:refresh']], null);
        self::assertSame(7, $response['type']);
        self::assertSame(17, $response['data']['components'][0]['type']);

        $expired = $this->interactions->handle($press + ['data' => ['custom_id' => 'someone-elses']], null);
        self::assertSame(4, $expired['type']);
        self::assertSame(
            DiscordRenderer::FLAG_COMPONENTS_V2 | DiscordRenderer::FLAG_EPHEMERAL,
            $expired['data']['flags'],
        );
        self::assertSame('bots.errors.expired', $expired['data']['components'][0]['components'][0]['content']);
    }

    public function test_form_opens_as_a_modal_and_its_answers_reach_the_command(): void
    {
        $modal = $this->interactions->handle([
            'type' => 2,
            'data' => [
                'name' => 'punish',
                'options' => [
                    ['name' => 'player', 'type' => 3, 'value' => 'Ann'],
                    ['name' => 'days', 'type' => 4, 'value' => 7],
                    ['name' => 'not_declared', 'type' => 3, 'value' => 'x'],
                ],
            ],
        ], null);

        self::assertSame(9, $modal['type']);
        self::assertSame('b:punish:apply:player=Ann', $modal['data']['custom_id']);
        self::assertSame([18, 18], array_column($modal['data']['components'], 'type'));
        self::assertSame(['Player' => 'Ann', 'days' => '7'], FakePunishCommand::$calls[0]->args);

        $response = $this->interactions->handle([
            'type' => 5,
            'member' => ['user' => ['id' => '42']],
            'guild_id' => '5',
            'data' => [
                'custom_id' => $modal['data']['custom_id'],
                'components' => [
                    ['type' => 18, 'component' => ['type' => 4, 'custom_id' => 'note', 'value' => 'wallhack']],
                    ['type' => 18, 'component' => ['type' => 21, 'custom_id' => 'term', 'value' => '7d']],
                    ['type' => 18, 'component' => ['type' => 3, 'custom_id' => 'reason', 'values' => ['cheat']]],
                    ['type' => 18, 'component' => ['type' => 3, 'custom_id' => 'servers', 'values' => ['1', '3']]],
                    ['type' => 1, 'components' => [['type' => 4, 'custom_id' => 'legacy', 'value' => 'row']]],
                    ['type' => 18, 'component' => ['type' => 4, 'custom_id' => 'player', 'value' => 'Forged']],
                ],
            ],
        ], null);

        self::assertSame(4, $response['type'], 'a form sent from a command has no message to redraw');
        $call = FakePunishCommand::$calls[1];
        self::assertSame('apply', $call->button);
        self::assertSame('42', $call->externalId);
        self::assertSame(
            [
                'note' => 'wallhack',
                'term' => '7d',
                'reason' => 'cheat',
                'servers' => '1,3',
                'legacy' => 'row',
                'player' => 'Ann',
            ],
            $call->args,
            'what the command put on the form wins over what was typed into it',
        );
    }

    public function test_autocomplete_offers_the_commands_choices_only_to_a_caller_who_may_run_it(): void
    {
        $typing = static fn(string $command): array => [
            'type' => 4,
            'user' => ['id' => '42'],
            'data' => [
                'name' => $command,
                'options' => [
                    ['name' => 'days', 'type' => 4, 'value' => 3],
                    ['name' => 'player', 'type' => 3, 'value' => 'an', 'focused' => true],
                ],
            ],
        ];

        self::assertSame(
            [
                'type' => 8,
                'data' => ['choices' => [['name' => 'Ann (an, 3)', 'value' => '7'], ['name' => 'Bob', 'value' => '8']]],
            ],
            $this->interactions->handle($typing('punish'), null),
        );
        self::assertSame(
            ['type' => 8, 'data' => ['choices' => []]],
            $this->interactions->handle($typing('secret'), null),
            'suggestions are data of the command',
        );
        self::assertSame(
            ['type' => 8, 'data' => ['choices' => []]],
            $this->interactions->handle($typing('online'), null),
        );
    }

    public function test_command_sync_puts_the_whole_list_to_the_server_or_site_wide(): void
    {
        $api = $this->api(new Response(200, [], '[]'), new Response(200, [], '[]'));
        $sync = new DiscordCommandSync($this->commands);

        self::assertSame(3, $sync->sync($api, '11', '22'));
        $request = $this->sent[0]['request'];
        self::assertSame('PUT', $request->getMethod());
        self::assertSame('https://discord.com/api/v10/applications/11/guilds/22/commands', (string) $request->getUri());
        self::assertSame('Bot ' . self::TOKEN, $request->getHeaderLine('Authorization'));

        $payload = json_decode((string) $request->getBody(), true);
        self::assertSame(['online', 'punish', 'secret'], array_column($payload, 'name'));
        self::assertSame(
            ['type' => 1, 'options' => []],
            array_intersect_key($payload[0], ['type' => 1, 'options' => 1]),
        );
        self::assertArrayNotHasKey('contexts', $payload[0], 'a server command lives in its server alone');
        self::assertSame(
            [
                [
                    'type' => 3,
                    'name' => 'reason',
                    'description' => 'Why',
                    'required' => true,
                    'choices' => [['name' => 'Cheats', 'value' => 'cheat']],
                ],
                [
                    'type' => 3,
                    'name' => 'player',
                    'description' => 'Player',
                    'required' => false,
                    'autocomplete' => true,
                ],
                ['type' => 4, 'name' => 'days', 'description' => 'Days', 'required' => false, 'max_value' => 30],
            ],
            $payload[1]['options'],
            'required options lead, names are lower case, a toggle is not asked',
        );

        $sync->sync($api, '11');
        self::assertSame('/api/v10/applications/11/commands', $this->sent[1]['request']->getUri()->getPath());
        $global = json_decode((string) $this->sent[1]['request']->getBody(), true)[0];
        self::assertSame([[0, 1, 2], [0]], [$global['contexts'], $global['integration_types']]);

        $this->expectException(DiscordApiException::class);
        $sync->sync($api, '11/../../users');
    }

    public function test_the_registered_list_carries_own_names_and_a_typed_old_or_switched_off_name_is_refused(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakeOnlineCommand());
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakePunishCommand());
        $commands = new BotCommands($registry, [
            'commands' => [
                'online' => ['name' => 'who'],
                'punish' => ['platforms' => ['telegram']],
            ],
        ]);
        $interactions = new DiscordInteractions($commands);

        self::assertSame(['who'], array_column(( new DiscordCommandSync($commands) )->payload(), 'name'));

        FakeOnlineCommand::$seen = ['', '', false];
        $interactions->handle(['type' => 2, 'user' => ['id' => '7'], 'data' => ['name' => 'who']], null);
        self::assertSame(['discord', '7', false], FakeOnlineCommand::$seen);

        foreach (['online', 'punish'] as $name) {
            $response = $interactions->handle([
                'type' => 2,
                'user' => ['id' => '7'],
                'data' => ['name' => $name],
            ], null);
            self::assertSame(
                'bots.errors.unknown',
                stripslashes($response['data']['components'][0]['components'][0]['content']),
            );
        }
        self::assertSame([], FakePunishCommand::$calls);
    }

    public function test_api_failure_names_its_reason_and_never_the_token(): void
    {
        $api = $this->api(
            new Response(401, [], '{"message":"401: Unauthorized","code":0}'),
            new Response(400, [], '{"message":"Invalid Form Body","errors":{"0":{"name":"bad"}}}'),
            new ConnectException('cURL error 28 for Bot ' . self::TOKEN, new Request('GET', '/')),
        );

        $failures = [];
        for ($i = 0; $i < 3; $i++) {
            try {
                $api->call('GET', '/applications/@me');
            } catch (DiscordApiException $e) {
                $failures[] = [$e->reason, $e->status];
                self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
            }
        }

        self::assertSame([['token', 401], ['api', 400], ['network', 0]], $failures);

        try {
            ( new DiscordApi('') )->call('GET', '/applications/@me');
            self::fail('a call without a token went out');
        } catch (DiscordApiException $e) {
            self::assertSame(DiscordApiException::TOKEN, $e->reason);
        }
    }

    public function test_notification_is_a_direct_components_v2_message_with_a_link_button(): void
    {
        $api = $this->api(new Response(200, [], '{"id":"777"}'), new Response(200, [], '{"id":"1"}'));

        DiscordChannel::deliver($api, '42', 'Order <b>paid</b>', 'Thanks, @everyone', 'https://example.test/orders/7');

        self::assertSame(['recipient_id' => '42'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        self::assertSame('/api/v10/channels/777/messages', $this->sent[1]['request']->getUri()->getPath());

        $message = json_decode((string) $this->sent[1]['request']->getBody(), true);
        self::assertSame(DiscordRenderer::FLAG_COMPONENTS_V2, $message['flags']);
        self::assertSame(['flags', 'components', 'allowed_mentions'], array_keys($message));
        self::assertSame(['parse' => []], $message['allowed_mentions'], 'a text never pings anyone');
        $inside = $message['components'][0]['components'];
        self::assertStringContainsString('Order paid', $inside[0]['content']);
        self::assertStringNotContainsString('@everyone', $inside[0]['content']);
        self::assertSame('https://example.test/orders/7', $inside[2]['components'][0]['url']);
    }

    public function test_roles_source_lists_assignable_roles_highest_first_with_their_colour(): void
    {
        $api = $this->api(
            new Response(
                200,
                [],
                (string) json_encode([
                    ['id' => '22', 'name' => '@everyone', 'position' => 0, 'color' => 0],
                    ['id' => '31', 'name' => 'VIP', 'position' => 2, 'color' => 0xF5A524],
                    ['id' => '32', 'name' => 'Booster', 'position' => 5, 'color' => 0, 'managed' => true],
                    [
                        'id' => '33',
                        'name' => 'Admin',
                        'position' => 7,
                        'color' => 1,
                        'colors' => ['primary_color' => 0xFF383C],
                    ],
                    ['id' => '34', 'name' => 'Member', 'position' => 1, 'color' => 0],
                ]),
            ),
        );

        self::assertSame(
            [
                ['value' => '33', 'label' => 'Admin', 'color' => '#ff383c'],
                ['value' => '31', 'label' => 'VIP', 'color' => '#f5a524'],
                ['value' => '34', 'label' => 'Member', 'color' => null],
            ],
            DiscordRoles::fetch($api, '22'),
        );
        self::assertSame('/api/v10/guilds/22/roles', $this->sent[0]['request']->getUri()->getPath());
    }

    public function test_a_rate_limited_call_says_how_long_to_wait(): void
    {
        $api = $this->api(
            new Response(429, ['Retry-After' => '2.4'], '{"message":"You are being rate limited.","retry_after":2.4}'),
            new Response(429, [], '{"message":"You are being rate limited.","retry_after":0.3}'),
            new Response(404, [], '{"message":"Unknown Member","code":10007}'),
        );
        $waits = [];
        for ($i = 0; $i < 3; $i++) {
            try {
                $api->call('GET', '/guilds/1/members/2');
            } catch (DiscordApiException $e) {
                $waits[] = [$e->status, $e->retryAfter];
            }
        }

        self::assertSame([[429, 3], [429, 1], [404, null]], $waits);
    }

    private function api(Response|ConnectException ...$queue): DiscordApi
    {
        $stack = HandlerStack::create(new MockHandler(array_values($queue)));
        $stack->push(Middleware::history($this->sent));

        return new DiscordApi(self::TOKEN, new Client(['handler' => $stack]));
    }
}
