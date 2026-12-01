<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\Confirm;
use Flute\Core\Bots\Discord\DiscordChannel;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Moderation\Bots\TakeCommand;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\BotCalls;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use Flute\Tests\Support\Moderation\ModerationHarness;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotTakeAndConfirmTest extends IntegrationTestCase
{
    use BotCalls;
    use ModerationHarness;

    private const SOURCE = 'phpunit_take';

    private const CHAT = '555000222';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
    }

    protected function tearDown(): void
    {
        db()->delete('inbox_claims')->where('source', self::SOURCE)->run();
        db()->delete('telegram_chats')->where('chat_id', self::CHAT)->run();
        $this->dropCreated();
        parent::tearDown();
    }

    public function test_take_claims_a_record_only_for_who_sees_it_and_only_once(): void
    {
        app(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, 'take.moderate'),
        );
        self::assertArrayHasKey(self::SOURCE, TakeCommand::sources());
        $press = ['s' => self::SOURCE, 'i' => '1'];

        $stranger = $this->bot('take', $this->account(5), $press, TakeCommand::GO);
        self::assertStringContainsString(__('bots.take.not_found'), self::said($stranger));

        $first = $this->account(5, 'take.moderate');
        $taken = $this->bot('take', $first, ['queue' => self::SOURCE, 'item' => '1']);
        self::assertStringContainsString(__('bots.take.done'), self::said($taken), self::said($taken));
        self::assertNotNull(self::button($taken, __('bots.take.open'))->url);
        self::assertCount(1, db()
            ->select()
            ->from('inbox_claims')
            ->where('source', self::SOURCE)
            ->where('user_id', $first->id));

        $complete = static fn($user, string $typed): array => ( new TakeCommand() )->complete(
            'queue',
            $typed,
            new BotRequest(BotRequest::DISCORD, $user, '1', 'take'),
        );
        self::assertArrayNotHasKey(
            self::SOURCE,
            $complete($this->account(5), ''),
            'a queue the caller cannot see is not offered',
        );
        self::assertArrayHasKey(self::SOURCE, $complete($first, ''));
        self::assertArrayHasKey(
            self::SOURCE,
            $complete($first, 'no such queue'),
            'nothing matching offers every queue of the caller',
        );
        self::assertSame(
            [],
            ( new TakeCommand() )->complete('item', '1', new BotRequest(BotRequest::DISCORD, $first, '1', 'take')),
        );

        $late = $this->bot('take', $this->account(5, 'take.moderate'), $press, TakeCommand::GO, BotRequest::DISCORD);
        self::assertStringContainsString((string) $first->name, self::said($late));
        self::assertSame(BotReply::TONE_BAD, $late->tone);
    }

    public function test_a_confirmation_is_spent_once_and_only_by_its_asker_on_its_platform(): void
    {
        $asker = new BotRequest(BotRequest::TELEGRAM, null, '42', 'x');
        $reply = Confirm::ask($asker, 'T', 'text', ['id' => 7]);
        self::assertTrue($reply->private);
        $yes = $reply->buttons[0][0];
        self::assertSame(Confirm::YES, $yes->name);
        $press = static fn(string $platform, string $caller): BotRequest => new BotRequest(
            $platform,
            null,
            $caller,
            'x',
            $yes->args,
            Confirm::YES,
        );

        self::assertNull(Confirm::take($press(BotRequest::TELEGRAM, '43')));
        self::assertNull(Confirm::take($press(BotRequest::DISCORD, '42')));
        self::assertSame(['id' => 7], Confirm::take($press(BotRequest::TELEGRAM, '42')));
        self::assertNull(Confirm::take($press(BotRequest::TELEGRAM, '42')), 'spent');
        self::assertNull(Confirm::take(
            new BotRequest(BotRequest::TELEGRAM, null, '42', 'x', ['k' => '../x'], Confirm::YES),
        ));
    }

    public function test_a_notification_with_a_bot_button_reaches_telegram_as_a_message_with_that_press(): void
    {
        config()->set('app.telegram_bot_token', '123456:' . str_repeat('A', 30));
        $user = $this->account(5);
        self::assertTrue(TelegramLinks::link($user->id, self::CHAT, null));
        $sent = [];
        $stack = HandlerStack::create(new MockHandler([new Response(
            200,
            [],
            '{"ok":true,"result":{"message_id":1}}',
        )]));
        $stack->push(Middleware::history($sent));
        app()->getContainer()->set(TelegramNotifier::class, new TelegramNotifier(new Client(['handler' => $stack])));
        $template = new NotificationTemplate();
        $template->title = 'Answered <b>#{id}</b>';
        $template->content = 'Staff wrote back.';

        app(NotificationChannelDispatcher::class)->sendToChannel('telegram', $template, $user, [
            'id' => 5,
            'url' => '/tickets/5',
            'bot' => ['command' => 'ticket', 'button' => 'reply', 'label' => 'bots.confirm.yes', 'args' => ['t' => 5]],
        ]);

        self::assertCount(1, $sent);
        $body = json_decode((string) $sent[0]['request']->getBody(), true);
        $json = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('Answered #5', $json, 'tags are dropped');
        self::assertStringContainsString(BotCallback::encode('ticket', 'reply', ['t' => '5']), $json);
        self::assertStringContainsString('/tickets/5', $json);
    }

    public function test_a_notice_puts_its_buttons_before_the_link(): void
    {
        $notice = DiscordChannel::notice('<i>T</i>', 'body', '/x', [BotButton::press('Reply', 'reply')]);
        self::assertSame('T', $notice->title);
        self::assertSame(
            ['Reply', __('bots.discord.open')],
            array_map(static fn(BotButton $b): string => $b->label, $notice->buttons[0]),
        );
    }
}
