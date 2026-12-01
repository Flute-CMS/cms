<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services {
    $GLOBALS['__tg_config'] = [];
    $GLOBALS['__tg_logs'] = [];

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['__tg_config'][$key] ?? $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class {
                public function warning(string $message, array $context = []): void
                {
                    $GLOBALS['__tg_logs'][] = $message . ' ' . json_encode($context);
                }
            };
        }
    }
}

namespace Flute\Core\Modules\Notifications\Telegram {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['__tg_config'][$key] ?? $default;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Notifications {
    use Flute\Core\Database\Entities\SocialNetwork;
    use Flute\Core\Database\Entities\UserSocialNetwork;
    use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
    use GuzzleHttp\Client;
    use GuzzleHttp\Exception\ConnectException;
    use GuzzleHttp\Handler\MockHandler;
    use GuzzleHttp\HandlerStack;
    use GuzzleHttp\Middleware;
    use GuzzleHttp\Psr7\Request;
    use GuzzleHttp\Psr7\Response;
    use PHPUnit\Framework\TestCase;

    final class TelegramNotifierTest extends TestCase
    {
        private const TOKEN = '123456:SECRET-token';

        /** @var list<array{request: Request}> */
        private array $history = [];

        protected function setUp(): void
        {
            $GLOBALS['__tg_config'] = ['app.telegram_bot_token' => self::TOKEN];
            $GLOBALS['__tg_logs'] = [];
            $this->history = [];
        }

        private function notifier(Response|ConnectException ...$responses): TelegramNotifier
        {
            $stack = HandlerStack::create(new MockHandler($responses));
            $stack->push(Middleware::history($this->history));

            return new TelegramNotifier(new Client(['handler' => $stack]));
        }

        public function test_channel_is_hidden_without_a_token(): void
        {
            self::assertTrue(TelegramNotifier::isConfigured());

            $GLOBALS['__tg_config'] = ['app.telegram_bot_token' => '   '];

            self::assertFalse(TelegramNotifier::isConfigured());
        }

        public function test_send_posts_html_message_to_bot_api(): void
        {
            $ok = $this->notifier(new Response(200, [], '{"ok":true,"result":{}}'))->send('4242', '<b>Hi</b>');

            self::assertTrue($ok);
            self::assertCount(1, $this->history);
            $request = $this->history[0]['request'];
            self::assertSame('POST', $request->getMethod());
            self::assertSame('/bot' . self::TOKEN . '/sendMessage', $request->getUri()->getPath());
            $body = json_decode((string) $request->getBody(), true);
            self::assertSame('4242', $body['chat_id']);
            self::assertSame('HTML', $body['parse_mode']);
        }

        public function test_api_rejection_is_logged_not_thrown(): void
        {
            $ok = $this->notifier(
                new Response(
                    403,
                    [],
                    '{"ok":false,"description":"Forbidden: bot can\'t initiate conversation with a user"}',
                ),
            )->send('4242', 'x');

            self::assertFalse($ok);
            self::assertStringContainsString('initiate conversation', $GLOBALS['__tg_logs'][0]);
        }

        public function test_network_failure_is_logged_without_leaking_the_token(): void
        {
            $request = new Request('POST', 'https://api.telegram.org/bot' . self::TOKEN . '/sendMessage');
            $ok = $this->notifier(new ConnectException(
                'Could not resolve https://api.telegram.org/bot' . self::TOKEN . '/sendMessage',
                $request,
            ))->send('4242', 'x');

            self::assertFalse($ok);
            self::assertCount(1, $GLOBALS['__tg_logs']);
            self::assertStringNotContainsString(self::TOKEN, $GLOBALS['__tg_logs'][0]);
        }

        public function test_no_request_without_token(): void
        {
            $GLOBALS['__tg_config'] = [];

            self::assertFalse($this->notifier()->send('4242', 'x'));
            self::assertCount(0, $this->history);
        }

        public function test_message_is_plain_text_escaped_for_html_mode(): void
        {
            $text = TelegramNotifier::formatMessage('Paid <3 & done', '<p>Amount: <b>100</b> &amp; more</p>');

            self::assertSame("<b>Paid &lt;3 &amp; done</b>\n\nAmount: 100 &amp; more", $text);
        }

        public function test_a_set_proxy_carries_every_message(): void
        {
            $GLOBALS['__tg_config']['app.telegram_proxy'] = 'socks5h://127.0.0.1:9';
            $started = microtime(true);

            self::assertFalse(( new TelegramNotifier() )->send('42', 'hello'));

            self::assertLessThan(2.0, microtime(true) - $started);
            $log = implode("\n", $GLOBALS['__tg_logs']);
            self::assertStringContainsString('127.0.0.1', $log);
            self::assertStringNotContainsString(self::TOKEN, $log);
        }

        public function test_chat_id_comes_from_linked_telegram_identity(): void
        {
            $steam = $this->identity('Steam', '76561198000000000');
            $telegram = $this->identity('Telegram', 'oidc-sub-value', ['telegram_id' => 987654321]);

            self::assertSame('987654321', TelegramNotifier::chatIdFrom([$steam, $telegram]));
            self::assertSame('555', TelegramNotifier::chatIdFrom([$this->identity('Telegram', '555')]));
            self::assertNull(TelegramNotifier::chatIdFrom([$this->identity('Telegram', 'not-numeric')]));
            self::assertNull(TelegramNotifier::chatIdFrom([$steam]));
        }

        private function identity(string $network, string $value, ?array $additional = null): UserSocialNetwork
        {
            $social = new SocialNetwork();
            $social->key = $network;

            $identity = new UserSocialNetwork();
            $identity->value = $value;
            $identity->socialNetwork = $social;
            $identity->setAdditional($additional);

            return $identity;
        }
    }
}
