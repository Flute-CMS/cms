<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['__tg_config'][$key] ?? $default;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Notifications {
    use Flute\Core\Cache\Contracts\CacheInterface;
    use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
    use Flute\Core\Modules\Notifications\Telegram\TelegramBotApi;
    use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
    use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;
    use Flute\Core\Modules\Notifications\Telegram\TelegramUpdates;
    use GuzzleHttp\Client;
    use GuzzleHttp\Exception\ConnectException;
    use GuzzleHttp\Handler\MockHandler;
    use GuzzleHttp\HandlerStack;
    use GuzzleHttp\Middleware;
    use GuzzleHttp\Psr7\Request;
    use GuzzleHttp\Psr7\Response;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class TelegramLinkingTest extends TestCase
    {
        private const TOKEN = '123456:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';

        /** @var list<array{request: Request}> */
        private array $history = [];

        protected function setUp(): void
        {
            $GLOBALS['__tg_config'] = [];
            $this->history = [];
        }

        public function test_code_is_single_use_and_bound_to_its_owner(): void
        {
            $links = new TelegramLinks($this->cache());
            $alice = $links->issue(7, 1000);
            $bob = $links->issue(8, 1000);

            self::assertMatchesRegularExpression('/^[a-f0-9]{24}$/', $alice);
            self::assertTrue($links->pending(7, 1000));
            self::assertSame(7, $links->consume($alice, 1001));
            self::assertNull($links->consume($alice, 1001), 'a used code must not link twice');
            self::assertFalse($links->pending(7, 1001));

            self::assertTrue($links->pending(8, 1001), "consuming Alice's code must not touch Bob's");
            self::assertSame(8, $links->consume($bob, 1002));
        }

        public function test_expired_code_is_rejected_and_burnt(): void
        {
            $links = new TelegramLinks($this->cache());
            $code = $links->issue(7, 1000);

            self::assertFalse($links->pending(7, 1000 + TelegramLinks::TTL + 1));
            self::assertNull($links->consume($code, 1000 + TelegramLinks::TTL + 1));
            self::assertNull($links->consume($code, 1000));
        }

        public function test_new_code_revokes_the_previous_one(): void
        {
            $links = new TelegramLinks($this->cache());
            $old = $links->issue(7, 1000);
            $new = $links->issue(7, 1000);

            self::assertNull($links->consume($old, 1001));
            self::assertSame(7, $links->consume($new, 1001));
        }

        public function test_unknown_or_malformed_code_links_nobody(): void
        {
            $links = new TelegramLinks($this->cache());
            $links->issue(7, 1000);

            self::assertNull($links->consume(str_repeat('a', 24), 1001));
            self::assertNull($links->consume('../../etc', 1001));
            self::assertNull($links->consume('', 1001));
        }

        public function test_deep_link_points_at_the_bot_with_the_code(): void
        {
            self::assertSame('https://t.me/site_bot?start=abc', TelegramLinks::deepLink('@site_bot', 'abc'));
        }

        public function test_webhook_secret_must_match_exactly(): void
        {
            self::assertTrue(TelegramUpdates::verifySecret('s3cret', 's3cret'));
            self::assertFalse(TelegramUpdates::verifySecret('s3cre', 's3cret'));
            self::assertFalse(TelegramUpdates::verifySecret(null, 's3cret'));
            self::assertFalse(TelegramUpdates::verifySecret('', ''), 'no secret configured = reject everything');
        }

        public function test_start_with_code_is_parsed_from_a_private_chat(): void
        {
            $parsed = TelegramUpdates::parseStart($this->update('/start 0123456789abcdef01234567', 'alice'));

            self::assertSame(['chat' => '4242', 'code' => '0123456789abcdef01234567', 'username' => 'alice'], $parsed);
            self::assertSame('', TelegramUpdates::parseStart($this->update('/start'))['code'] ?? null);
            self::assertSame('x', TelegramUpdates::parseStart($this->update('/start@site_bot x'))['code'] ?? null);
        }

        public function test_other_updates_are_ignored(): void
        {
            self::assertNull(TelegramUpdates::parseStart($this->update('hello')));
            self::assertNull(TelegramUpdates::parseStart($this->update('/start a b')));
            self::assertNull(TelegramUpdates::parseStart($this->update('/start x', null, 'group')));
            self::assertNull(TelegramUpdates::parseStart(['edited_message' => []]));
            self::assertNull(TelegramUpdates::parseStart([
                'message' => [
                    'chat' => ['type' => 'private', 'id' => 'x'],
                    'text' => '/start',
                ],
            ]));
        }

        /** @return iterable<string, array{Response|ConnectException, string}> */
        public static function getMeFailures(): iterable
        {
            yield 'revoked token' => [
                new Response(401, [], '{"ok":false,"error_code":401,"description":"Unauthorized"}'),
                TelegramApiException::TOKEN,
            ];
            yield 'unknown token' => [
                new Response(404, [], '{"ok":false,"error_code":404,"description":"Not Found"}'),
                TelegramApiException::TOKEN,
            ];
            yield 'telegram down' => [new Response(502, [], '<html>Bad Gateway</html>'), TelegramApiException::API];
            yield 'rate limited' => [
                new Response(429, [], '{"ok":false,"error_code":429,"description":"Too Many Requests"}'),
                TelegramApiException::API,
            ];
            yield 'network' => [
                new ConnectException(
                    'Could not resolve host for bot' . self::TOKEN,
                    new Request('POST', 'https://api.telegram.org/'),
                ),
                TelegramApiException::NETWORK,
            ];
        }

        #[DataProvider('getMeFailures')]
        public function test_get_me_errors_map_to_what_the_admin_can_fix(
            Response|ConnectException $answer,
            string $reason,
        ): void {
            try {
                $this->api($answer)->getMe();
                self::fail('getMe must throw');
            } catch (TelegramApiException $e) {
                self::assertSame($reason, $e->reason);
                self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
            }
        }

        public function test_malformed_token_fails_without_a_request(): void
        {
            try {
                ( new TelegramBotApi('not a token', $this->client()) )->getMe();
                self::fail('must throw');
            } catch (TelegramApiException $e) {
                self::assertSame(TelegramApiException::TOKEN, $e->reason);
            }
            self::assertCount(0, $this->history);
        }

        public function test_get_me_returns_the_bot(): void
        {
            $bot = $this->api(
                new Response(
                    200,
                    [],
                    '{"ok":true,"result":{"id":123456,"is_bot":true,"first_name":"Site","username":"site_bot"}}',
                ),
            )->getMe();

            self::assertSame(['id' => 123456, 'username' => 'site_bot', 'name' => 'Site'], $bot);
            self::assertSame('/bot' . self::TOKEN . '/getMe', $this->history[0]['request']->getUri()->getPath());
        }

        public function test_api_base_can_point_at_a_self_hosted_server(): void
        {
            $GLOBALS['__tg_config'] = ['app.telegram_api_url' => 'http://127.0.0.1:8081/'];

            self::assertSame('http://127.0.0.1:8081/bot', TelegramBotApi::base());
        }

        #[DataProvider('hosts')]
        public function test_webhook_only_for_public_https(string $url, bool $public): void
        {
            self::assertSame($public, TelegramSetup::isPublicHttps($url));
        }

        /** @return iterable<array{string, bool}> */
        public static function hosts(): iterable
        {
            yield ['https://example.com/telegram/webhook', true];
            yield ['https://play.server.ru/telegram/webhook', true];
            yield ['http://example.com/telegram/webhook', false];
            yield ['https://localhost/telegram/webhook', false];
            yield ['https://127.0.0.1:8095/telegram/webhook', false];
            yield ['https://192.168.1.10/telegram/webhook', false];
            yield ['https://flute.test/telegram/webhook', false];
            yield ['https://myhost/telegram/webhook', false];
            yield ['https://8.8.8.8/telegram/webhook', true];
        }

        public function test_flood_control_says_how_long_to_wait(): void
        {
            $api = new TelegramBotApi(self::TOKEN, $this->client(
                new Response(
                    429,
                    [],
                    '{"ok":false,"error_code":429,"description":"Too Many Requests: retry after 7","parameters":{"retry_after":7}}',
                ),
                new Response(400, [], '{"ok":false,"error_code":400,"description":"Bad Request: chat not found"}'),
            ));
            $seen = [];
            for ($i = 0; $i < 2; $i++) {
                try {
                    $api->call('getChatMember', ['chat_id' => '@x', 'user_id' => 1]);
                } catch (TelegramApiException $e) {
                    $seen[] = [$e->status, $e->retryAfter];
                }
            }

            self::assertSame([[429, 7], [400, null]], $seen);
        }

        private function api(Response|ConnectException $answer): TelegramBotApi
        {
            return new TelegramBotApi(self::TOKEN, $this->client($answer));
        }

        private function client(Response|ConnectException ...$answers): Client
        {
            $stack = HandlerStack::create(new MockHandler($answers));
            $stack->push(Middleware::history($this->history));

            return new Client(['handler' => $stack]);
        }

        /** @return array<string, mixed> */
        private function update(string $text, ?string $username = null, string $type = 'private'): array
        {
            return [
                'update_id' => 1,
                'message' => [
                    'chat' => ['id' => 4242, 'type' => $type],
                    'from' => $username !== null ? ['id' => 4242, 'username' => $username] : ['id' => 4242],
                    'text' => $text,
                ],
            ];
        }

        private function cache(): CacheInterface
        {
            return new class implements CacheInterface {
                /** @var array<string, mixed> */
                private array $items = [];

                public function get(string $key, $default = null)
                {
                    return $this->items[$key] ?? $default;
                }

                public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
                {
                    $this->items[$key] = $value;

                    return true;
                }

                public function has(string $key): bool
                {
                    return isset($this->items[$key]);
                }

                public function callback(string $key, callable $callback, int $ttl = 0, array $tags = [])
                {
                    return $this->items[$key] ??= $callback();
                }

                public function delete(string $key): bool
                {
                    unset($this->items[$key]);

                    return true;
                }

                public function clear(): bool
                {
                    $this->items = [];

                    return true;
                }

                public function tagKey(string $tag, string $key): void
                {
                }

                public function deleteByTag(string $tag): void
                {
                }

                public function deleteImmediately(string $key): bool
                {
                    return $this->delete($key);
                }
            };
        }
    }
}
