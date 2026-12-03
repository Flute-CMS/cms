<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Admin\Packages\Discord\Handlers\SaveDiscordBotAction;
use Flute\Admin\Packages\Discord\Support\DiscordSteps;
use Flute\Admin\Packages\Telegram\Handlers\ConnectTelegramAction;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramBotApi;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotProxyTest extends IntegrationTestCase
{
    private const TOKEN = '123456:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';

    private const DEAD_PROXY = 'socks5h://user:s3cret@127.0.0.1:9';

    private ?DatabaseInterface $db = null;

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            $this->db->rollback();
            cache()->delete('discord.setup.result');
            OutboundHttp::global()->getBreaker()?->success('telegram');
            OutboundHttp::global()->getBreaker()?->success('discord_bot');
        }

        parent::tearDown();
    }

    public function test_every_telegram_call_goes_through_the_proxy_and_fails_fast_when_it_is_down(): void
    {
        $this->boot();
        config()->set('app.telegram_proxy', self::DEAD_PROXY);
        OutboundHttp::global()->getBreaker()?->success('telegram');
        $started = microtime(true);

        try {
            TelegramBotApi::configured()->getMe();
            self::fail('a dead proxy must surface as a network error');
        } catch (TelegramApiException $e) {
            self::assertSame(TelegramApiException::NETWORK, $e->reason);
            self::assertStringContainsString('127.0.0.1', $e->getMessage());
            self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
        }

        self::assertLessThan(3.0, microtime(true) - $started);
    }

    public function test_telegram_connect_refuses_a_malformed_proxy_and_points_at_a_dead_one(): void
    {
        $this->boot();

        $bad = ( new ConnectTelegramAction() )(PageContext::permissive([
            'token' => self::TOKEN,
            'proxy' => 'ftp://1.2.3.4',
        ]));
        self::assertArrayHasKey('proxy', self::errors($bad));

        $dead = ( new ConnectTelegramAction() )(PageContext::permissive([
            'token' => self::TOKEN,
            'proxy' => self::DEAD_PROXY,
        ]));
        self::assertStringContainsStringIgnoringCase('proxy', (string) ( self::errors($dead)['_form'] ?? '' ));
    }

    public function test_the_discord_wizard_stores_the_proxy_and_keeps_its_password(): void
    {
        $this->boot();
        $social = SocialNetwork::findOne(['key' => 'Discord']) ?? new SocialNetwork();
        $social->key = 'Discord';
        $social->icon = 'si.brands.discord';
        $social->enabled = true;
        $social->allowToRegister = true;
        $social->cooldownTime = 0;
        $social->settings = [
            'keys' => ['id' => '123456789012345678', 'token' => 'bot-token'],
            'proxy' => self::DEAD_PROXY,
        ];
        $social->saveOrFail();

        template()->addNamespace(
            'admin-discord',
            BASE_PATH . 'app/Core/Modules/Admin/Packages/Discord/Resources/views',
        );
        $form = (string) json_encode(array_map(static fn($node): array => $node->toArray(), DiscordSteps::bot()));
        self::assertStringContainsString('socks5h:\/\/user@127.0.0.1:9', $form);
        self::assertStringNotContainsString('s3cret', $form);

        ( new SaveDiscordBotAction() )(PageContext::permissive([
            'token' => '',
            'proxy' => 'socks5h://user@127.0.0.1:9',
        ]));
        self::assertSame(self::DEAD_PROXY, $this->discordProxy());

        $bad = ( new SaveDiscordBotAction() )(PageContext::permissive(['token' => '', 'proxy' => 'not a proxy']));
        self::assertArrayHasKey('proxy', self::errors($bad));
        self::assertSame(self::DEAD_PROXY, $this->discordProxy());

        ( new SaveDiscordBotAction() )(PageContext::permissive(['token' => '', 'proxy' => '']));
        self::assertNull($this->discordProxy());
    }

    private function boot(): void
    {
        $app = $this->bootApp('/admin/discord');
        $app->setLang('en');
        $this->db = $app->get(DatabaseConnection::class)->getDbal()->database();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db->begin();
        config()->set('app.telegram_bot_token', self::TOKEN);
    }

    /** @return array<string, mixed> */
    private static function errors(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:form.errors') {
                return (array) $operation['payload']['errors'];
            }
        }

        return [];
    }

    private function discordProxy(): ?string
    {
        $raw = $this->db
            ?->select('settings')
            ->from('social_networks')
            ->where('key', 'Discord')
            ->run()
            ->fetchColumn();

        return json_decode((string) $raw, true)['proxy'] ?? null ?: null;
    }
}
