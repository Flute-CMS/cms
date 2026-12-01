<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Webhooks;

use Flute\Core\Webhooks\DiscordBody;
use Flute\Core\Webhooks\WebhookCard;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class DiscordBodyTest extends FluteTestCase
{
    private const EVENT = 'unit_discord.shipped';

    protected function tearDown(): void
    {
        WebhookEvents::forget(self::EVENT);

        parent::tearDown();
    }

    public function test_a_presented_event_becomes_one_embed(): void
    {
        WebhookEvents::register(
            self::EVENT,
            'x.y',
            null,
            static fn(array $payload, string $locale): WebhookCard => new WebhookCard(
                'Order ' . $payload['id'] . ' [' . $locale . ']',
                'Three items',
                'https://site.test/orders/7',
                ['Buyer' => 'neo', 'Empty' => ''],
                WebhookCard::SUCCESS,
            ),
        );

        $body = DiscordBody::build(self::EVENT, ['id' => 7], 'ru', 1_760_000_000);

        self::assertSame(['parse' => []], $body['allowed_mentions']);
        self::assertCount(1, $body['embeds']);
        self::assertSame(
            [
                'title' => 'Order 7 [ru]',
                'color' => 0x17B26A,
                'timestamp' => '2025-10-09T08:53:20Z',
                'description' => 'Three items',
                'url' => 'https://site.test/orders/7',
                'fields' => [['name' => 'Buyer', 'value' => 'neo', 'inline' => true]],
            ],
            $body['embeds'][0],
        );
    }

    public function test_long_text_is_cut_to_what_discord_accepts(): void
    {
        $fields = [];
        for ($i = 0; $i < 40; $i++) {
            $fields['f' . $i] = str_repeat('v', 2000);
        }

        WebhookEvents::register(
            self::EVENT,
            'x.y',
            null,
            static fn(): WebhookCard => new WebhookCard(
                str_repeat('t', 500),
                str_repeat('d', 5000),
                'javascript:alert(1)',
                $fields,
                'no-such-tone',
            ),
        );

        $embed = DiscordBody::build(self::EVENT, [], 'en')['embeds'][0];

        self::assertSame(256, mb_strlen($embed['title']));
        self::assertSame(4096, mb_strlen($embed['description']));
        self::assertCount(25, $embed['fields']);
        self::assertSame(1024, mb_strlen($embed['fields'][0]['value']));
        self::assertArrayNotHasKey('url', $embed);
        self::assertSame(0x1570EF, $embed['color']);
    }

    #[DataProvider('addresses')]
    public function test_only_a_discord_webhook_address_is_accepted(string $url, bool $accepted): void
    {
        self::assertSame($accepted, DiscordBody::accepts($url));
    }

    /** @return array<string, array{string, bool}> */
    public static function addresses(): array
    {
        return [
            'discord' => ['https://discord.com/api/webhooks/1/token', true],
            'legacy host' => ['https://discordapp.com/api/webhooks/1/token', true],
            'canary' => ['https://canary.discord.com/api/webhooks/1/token', true],
            'upper-case host' => ['https://DISCORD.com/api/webhooks/1/token', true],
            'other path' => ['https://discord.com/api/users/@me', false],
            'look-alike host' => ['https://discord.com.evil.test/api/webhooks/1/token', false],
            'host in the path' => ['https://evil.test/discord.com/api/webhooks/1/token', false],
            'credentials trick' => ['https://discord.com@evil.test/api/webhooks/1/token', false],
            'own endpoint' => ['https://8.8.8.8/hook', false],
        ];
    }

    public function test_a_discord_subscription_cannot_point_elsewhere(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ( new WebhookService() )->assertDeliverable('https://8.8.8.8/hook', WebhookService::DISCORD);
    }

    public function test_an_unknown_format_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ( new WebhookService() )->assertDeliverable('https://8.8.8.8/hook', 'vk');
    }

    public function test_the_json_format_keeps_the_plain_address_rule(): void
    {
        self::assertSame(['8.8.8.8'], ( new WebhookService() )->assertDeliverable('https://8.8.8.8/hook', 'json'));
    }
}
