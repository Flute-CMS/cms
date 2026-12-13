<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;
use Flute\Core\Modules\Notifications\Telegram\TelegramUpdates;
use Flute\Core\Resilience\Locks;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\FakeFormCommand;
use Flute\Tests\Support\Bots\FakeGrantCommand;
use Flute\Tests\Support\Bots\FakePickCommand;
use Flute\Tests\Support\Bots\FakeStaffCommand;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TelegramBotTest extends IntegrationTestCase
{
    private const TOKEN = '123456:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';
    private const USER = 990000042;
    private const GROUP = -100990000042;

    /** @var list<array{request: \Psr\Http\Message\RequestInterface}> */
    private array $history = [];

    private ?DatabaseInterface $db = null;

    private ?SurfaceRegistry $registry = null;

    private ?Client $client = null;

    private int $updateId = 0;

    private ?MockHandler $mock = null;

    protected function tearDown(): void
    {
        $this->db?->rollback();
        cache()->delete('telegram.rich.unsupported');
        cache()->delete('telegram.form.' . self::USER . '.' . self::USER);
        cache()->delete('telegram.updates.offset');
        foreach ([-60, 0, 60] as $shift) {
            cache()->delete(TelegramUpdates::RATE . self::USER . '.' . intdiv(time() + $shift, 60));
        }

        parent::tearDown();
    }

    public function test_a_command_is_answered_with_a_rich_message(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->message('/online'));

        self::assertSame(['sendRichMessage'], $this->methods());
        $sent = $this->body(0);
        self::assertSame((string) self::USER, $sent['chat_id']);
        self::assertSame('heading', $sent['rich_message']['blocks'][0]['type']);
        self::assertArrayNotHasKey('ephemeral_message_parameters', $sent);
    }

    public function test_a_flooding_sender_is_dropped_silently(): void
    {
        $bot = $this->bot(self::ok());
        $minute = intdiv(time(), 60);
        foreach ([$minute, $minute + 1] as $spent) {
            cache()->set(TelegramUpdates::RATE . self::USER . '.' . $spent, 20, 180);
        }

        $bot->handle($this->message('/online'));

        self::assertSame([], $this->methods());
    }

    public function test_a_server_without_rich_messages_gets_html_and_is_remembered(): void
    {
        $bot = $this->bot(self::error(400, 'Bad Request: method not found'), self::ok(), self::ok());

        $bot->handle($this->message('/online'));
        $bot->handle($this->message('/online'));

        self::assertSame(['sendRichMessage', 'sendMessage', 'sendMessage'], $this->methods());
        self::assertSame('HTML', $this->body(1)['parse_mode']);
        self::assertStringContainsString('<b>', $this->body(1)['text']);
    }

    public function test_a_chat_that_refuses_both_formats_does_not_switch_rich_messages_off(): void
    {
        $bot = $this->bot(self::error(403, 'Forbidden: bot was blocked by the user'), self::error(403, 'Forbidden'));

        try {
            $bot->handle($this->message('/online'));
            self::fail('an answer that reached nobody must surface');
        } catch (TelegramApiException $e) {
            self::assertSame(403, $e->status);
        }

        self::assertNull(cache()->get('telegram.rich.unsupported'));
    }

    public function test_a_pressed_button_is_answered_and_redraws_its_message(): void
    {
        $bot = $this->bot(self::ok(), self::ok());

        $bot->handle($this->press(BotCallback::encode('online', 'refresh'), 77));

        self::assertSame(['answerCallbackQuery', 'editMessageText'], $this->methods());
        self::assertSame('cb-1', $this->body(0)['callback_query_id']);
        self::assertArrayNotHasKey('text', $this->body(0));
        self::assertSame(77, $this->body(1)['message_id']);
        self::assertArrayHasKey('rich_message', $this->body(1));
    }

    public function test_an_unchanged_message_counts_as_redrawn(): void
    {
        $bot = $this->bot(self::ok(), self::error(400, 'Bad Request: message is not modified'));

        $bot->handle($this->press(BotCallback::encode('online', 'refresh'), 77));

        self::assertSame(['answerCallbackQuery', 'editMessageText'], $this->methods());
    }

    public function test_an_expired_button_only_says_so(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->press('t:' . str_repeat('a', 24), 77));

        self::assertSame(['answerCallbackQuery'], $this->methods());
        self::assertSame(__('bots.errors.expired'), $this->body(0)['text']);
    }

    public function test_a_group_ignores_commands_that_are_not_ours(): void
    {
        $bot = $this->bot();

        $bot->handle($this->message('/someoneelses', self::GROUP));
        $bot->handle($this->message('/online@other_bot', self::GROUP));
        $bot->handle($this->message('just talking', self::GROUP));

        self::assertSame([], $this->methods());
    }

    public function test_a_private_chat_is_told_the_command_is_unknown(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->message('/someoneelses'));

        self::assertSame(['sendRichMessage'], $this->methods());
        self::assertSame(__('bots.errors.unknown'), $this->body(0)['rich_message']['blocks'][0]['text']);
    }

    public function test_a_private_answer_in_a_group_goes_to_the_private_chat(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->message('/me@Site_Bot', self::GROUP));

        self::assertSame(['sendRichMessage'], $this->methods());
        self::assertSame((string) self::USER, $this->body(0)['chat_id'], 'a refusal must not be posted to the group');
    }

    public function test_an_ephemeral_command_is_answered_ephemerally_and_falls_back_to_the_private_chat(): void
    {
        $bot = $this->bot(self::ok(), self::error(400, 'Bad Request: ephemeral message expired'), self::ok());
        $update = $this->message('/me', self::GROUP);
        $update['message']['ephemeral_message_id'] = 'eph-9';

        $bot->handle($update);
        $update['update_id']++;
        $bot->handle($update);

        self::assertSame(['sendRichMessage', 'sendRichMessage', 'sendRichMessage'], $this->methods());
        self::assertSame((string) self::GROUP, $this->body(0)['chat_id']);
        self::assertSame(['receiver_user_id' => self::USER], $this->body(0)['ephemeral_message_parameters']);
        self::assertSame(['ephemeral_message_id' => 'eph-9'], $this->body(0)['reply_parameters']);
        self::assertSame((string) self::USER, $this->body(2)['chat_id']);
        self::assertArrayNotHasKey('ephemeral_message_parameters', $this->body(2));
    }

    public function test_an_ephemeral_command_is_never_answered_in_front_of_the_group(): void
    {
        $bot = $this->bot(self::ok());
        $update = $this->message('/online', self::GROUP);
        $update['message']['ephemeral_message_id'] = 'eph-9';

        $bot->handle($update);

        self::assertSame(['sendRichMessage'], $this->methods());
        self::assertSame(self::USER, $this->body(0)['ephemeral_message_parameters']['receiver_user_id']);
    }

    public function test_a_form_called_in_a_group_is_asked_in_the_private_chat(): void
    {
        $bot = $this->bot(self::ok(), self::ok());

        $bot->handle($this->message('/tgform', self::GROUP));

        self::assertSame(['sendMessage', 'sendRichMessage'], $this->methods());
        self::assertSame((string) self::USER, $this->body(0)['chat_id']);
        self::assertSame((string) self::GROUP, $this->body(1)['chat_id']);
    }

    public function test_someone_who_never_started_the_bot_is_told_where_the_answer_waits(): void
    {
        $bot = $this->bot(
            self::error(403, 'Forbidden: bot can\'t initiate conversation with a user'),
            self::error(403, 'Forbidden'),
            self::ok(),
        );

        $bot->handle($this->message('/me', self::GROUP));

        self::assertSame(['sendRichMessage', 'sendMessage', 'sendMessage'], $this->methods());
        self::assertSame((string) self::GROUP, $this->body(2)['chat_id']);
        self::assertSame(__('bots.telegram.open_private'), $this->body(2)['text']);
    }

    public function test_start_with_a_code_still_links_the_chat(): void
    {
        $bot = $this->bot(self::ok(), self::ok());
        $user = User::query()->fetchOne();
        self::assertInstanceOf(User::class, $user);
        $code = ( new TelegramLinks() )->issue((int) $user->id);

        $bot->handle($this->message('/start ' . $code));

        self::assertSame((string) self::USER, TelegramLinks::chatFor($user)?->chat_id);
        $sent = array_search('sendRichMessage', $this->methods(), true);
        self::assertIsInt($sent);
        self::assertSame((string) self::USER, $this->body($sent)['chat_id']);
        self::assertSame(
            [],
            array_diff($this->methods(), ['sendRichMessage', 'setMyCommands']),
            'a staff account also gets its own menu',
        );
        $blocks = $this->body($sent)['rich_message']['blocks'];
        self::assertSame(strtr(__('bots.welcome.title'), [':name' => (string) $user->name]), $blocks[0]['text']);
        $buttons = array_merge(...array_column(
            array_filter($blocks, static fn(array $b): bool => $b['type'] === 'buttons'),
            'buttons',
        ));
        self::assertContains(__('bots.help.button'), array_column($buttons, 'text'));
        self::assertContains(
            BotCallback::encode('online', BotCallback::RUN),
            array_column($buttons, 'callback_data'),
            'the greeting offers the main commands as buttons',
        );
    }

    public function test_a_chat_linked_to_one_account_is_not_taken_by_another(): void
    {
        $bot = $this->bot(self::ok(), self::ok());
        [$owner, $other] = User::query()->limit(2)->fetchAll();
        TelegramLinks::link((int) $owner->id, (string) self::USER, null);
        $code = ( new TelegramLinks() )->issue((int) $other->id);

        $bot->handle($this->message('/start ' . $code));

        self::assertSame((string) self::USER, TelegramLinks::chatFor($owner)?->chat_id);
        self::assertNull(TelegramLinks::chatFor($other));
        self::assertStringContainsString(strtr(__('profile.telegram.bot.taken'), [':site' => (string) config(
            'app.name',
            '',
        )]), (string) json_encode($this->body(0), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_linked_chat_calls_commands_as_its_site_user(): void
    {
        $bot = $this->bot(self::ok());
        $user = User::query()->fetchOne();
        self::assertInstanceOf(User::class, $user);
        TelegramLinks::link((int) $user->id, (string) self::USER, null);

        $bot->handle($this->message('/tgform seen'));

        self::assertSame($user->id, FakeFormCommand::$last?->user?->id);
        self::assertSame(['kind' => 'seen'], FakeFormCommand::$last->args);
    }

    public function test_a_telegram_login_is_the_link_whether_it_came_from_1x_or_openid(): void
    {
        $bot = $this->bot(self::ok(), self::ok(), self::ok());
        $network = SocialNetwork::findOne(['key' => 'Telegram']);
        if (!$network instanceof SocialNetwork) {
            $network = new SocialNetwork();
            $network->key = 'Telegram';
            $network->icon = '';
            $network->enabled = false;
            $network->allowToRegister = false;
            $network->save();
        }
        $login = static function (string $value, ?array $additional) use ($network): User {
            $user = new User();
            $user->name = 'PHPUnit Telegram ' . $value;
            $user->save();
            $link = new UserSocialNetwork();
            $link->user = $user;
            $link->socialNetwork = $network;
            $link->value = $value;
            $link->setAdditional($additional);
            $link->save();

            return $user;
        };

        // Another account whose id only contains the sender's digits is not the sender.
        $login('oidc-other', ['telegram_id' => self::USER * 10]);
        $bot->handle($this->message('/tgform seen'));
        self::assertNull(self::caller());

        $openId = $login('oidc-sub', ['telegram_id' => self::USER]);
        $bot->handle($this->message('/tgform seen'));
        self::assertSame($openId->id, self::caller());

        UserSocialNetwork::findOne(['value' => 'oidc-sub'])?->delete();
        $legacy = $login((string) self::USER, null);
        $bot->handle($this->message('/tgform seen'));
        self::assertSame($legacy->id, self::caller());
    }

    private static function caller(): ?int
    {
        return FakeFormCommand::$last?->user?->id;
    }

    public function test_a_form_asks_field_by_field_and_calls_the_command_with_the_answers(): void
    {
        $bot = $this->bot(...array_fill(0, 7, self::ok()));

        $bot->handle($this->message('/tgform'));
        self::assertSame(['sendMessage'], $this->methods());
        $keyboard = $this->body(0)['reply_markup']['inline_keyboard'];
        self::assertSame(['Alpha', 'Beta'], array_column($keyboard[0], 'text'));
        self::assertSame([__('bots.form.cancel')], array_column($keyboard[1], 'text'), 'a required field has no Skip');

        $bot->handle($this->press($keyboard[0][1]['callback_data'], 78));
        self::assertSame(['answerCallbackQuery', 'editMessageText', 'sendMessage'], array_slice($this->methods(), 1));
        self::assertTrue($this->body(3)['reply_markup']['force_reply']);
        self::assertNull(FakeFormCommand::$last?->button, 'the command must not see form buttons');

        $bot->handle($this->message(str_repeat('x', 21)));
        self::assertSame('sendMessage', $this->methods()[4], 'a too long answer is asked again');
        self::assertTrue($this->body(4)['reply_markup']['force_reply']);

        $bot->handle($this->message('hello'));
        self::assertSame('sendRichMessage', $this->methods()[5]);
        self::assertSame('submit', FakeFormCommand::$last?->button);
        self::assertSame(['keep' => '1', 'kind' => 'b', 'note' => 'hello'], FakeFormCommand::$last->args);

        $bot->handle($this->message('hello again'));
        self::assertSame('submit', FakeFormCommand::$last->button, 'a finished form takes no more answers');
        self::assertSame(__('bots.telegram.not_understood'), $this->body(6)['rich_message']['blocks'][0]['text']);
    }

    public function test_a_checklist_ticks_options_and_groups_and_a_term_can_be_typed(): void
    {
        $bot = $this->bot(...array_fill(0, 14, self::ok()));

        $bot->handle($this->message('/tggrant'));
        $keyboard = $this->body(0)['reply_markup']['inline_keyboard'];
        self::assertSame(["\u{2705} A", "\u{2705} B"], array_column($keyboard[0], 'text'), 'the default is ticked');
        self::assertSame(['C'], array_column($keyboard[1], 'text'));
        self::assertSame([__('bots.form.all_of', [':group' => 'EU'])], array_column($keyboard[2], 'text'));

        $bot->handle($this->press($keyboard[1][0]['callback_data'], 78));
        self::assertSame('editMessageReplyMarkup', $this->methods()[2]);
        self::assertSame(["\u{2705} C"], array_column($this->body(2)['reply_markup']['inline_keyboard'][1], 'text'));

        $bot->handle($this->press($keyboard[2][0]['callback_data'], 78));
        $keyboard = $this->body(4)['reply_markup']['inline_keyboard'];
        self::assertSame(['A', 'B'], array_column($keyboard[0], 'text'), 'a fully ticked group is cleared');

        $bot->handle($this->press($keyboard[3][0]['callback_data'], 78));
        self::assertSame(
            ['answerCallbackQuery', 'editMessageText', 'sendMessage'],
            array_slice($this->methods(), 5, 3),
        );
        $terms = $this->body(7)['reply_markup']['inline_keyboard'];
        self::assertSame(['Day', 'Forever'], array_column($terms[0], 'text'));
        self::assertSame([__('bots.form.other_term')], array_column($terms[1], 'text'));

        $bot->handle($this->press($terms[1][0]['callback_data'], 79));
        self::assertTrue($this->body(10)['reply_markup']['force_reply'], 'another term is typed');

        $bot->handle($this->message('2w'));
        self::assertSame(['server' => '3', 'term' => '1209600s'], FakeGrantCommand::$last?->args);
        self::assertSame(['server' => [3], 'term' => 1209600], FakeGrantCommand::$values);
    }

    public function test_a_cancelled_form_never_reaches_the_command(): void
    {
        $bot = $this->bot(self::ok(), self::ok(), self::ok(), self::ok());

        $bot->handle($this->message('/tgform'));
        $cancel = $this->body(0)['reply_markup']['inline_keyboard'][1][0]['callback_data'];
        $bot->handle($this->press($cancel, 78));
        $bot->handle($this->message('hello'));

        self::assertSame(
            ['sendMessage', 'answerCallbackQuery', 'editMessageText', 'sendRichMessage'],
            $this->methods(),
        );
        self::assertNull(FakeFormCommand::$last?->button);
    }

    public function test_start_drops_an_open_form(): void
    {
        $bot = $this->bot(...array_fill(0, 6, self::ok()));

        $bot->handle($this->message('/tgform'));
        $bot->handle($this->message('/start'));
        $bot->handle($this->message('hello'));

        self::assertNull(FakeFormCommand::$last?->button);
        self::assertSame(__('bots.telegram.not_understood'), $this->body(2)['rich_message']['blocks'][0]['text']);
    }

    public function test_the_command_menu_lists_shared_commands_and_survives_an_older_server(): void
    {
        $this->bot(self::error(400, 'Bad Request: unknown field is_ephemeral'), self::ok());

        $count = ( new TelegramSetup($this->client, new BotCommands($this->registry)) )->syncCommands('Link');

        self::assertSame(['setMyCommands', 'setMyCommands'], $this->methods());
        $first = array_column($this->body(0)['commands'], null, 'command');
        self::assertCount($count, $first);
        self::assertSame('Link', $first['start']['description']);
        self::assertTrue($first['me']['is_ephemeral']);
        self::assertArrayNotHasKey('tgstaff', $first, 'staff commands stay out of the common menu');
        self::assertArrayNotHasKey('is_ephemeral', $first['online']);
        self::assertSame(
            [],
            array_filter($this->body(1)['commands'], static fn(array $c): bool => isset($c['is_ephemeral'])),
        );
    }

    public function test_the_same_update_is_answered_once(): void
    {
        $bot = $this->bot(self::ok());
        $update = $this->message('/online');

        $bot->handle($update);
        $bot->handle($update);

        self::assertSame(['sendRichMessage'], $this->methods());
    }

    public function test_two_polls_reading_one_batch_answer_it_once_and_a_busy_poll_is_skipped(): void
    {
        $bot = $this->bot();
        $batch = new Response(200, [], (string) json_encode(['ok' => true, 'result' => [$this->message('/online')]]));
        $this->mock->append($batch, self::ok(), clone $batch);
        config()->set('app.telegram_updates', 'polling');

        $bot->poll(false);
        cache()->delete('telegram.updates.offset');
        $bot->poll(false);
        self::assertSame(['getUpdates', 'sendRichMessage', 'getUpdates'], $this->methods());

        $held = Locks::acquire('telegram.poll', 30);
        self::assertNotNull($held);
        $bot->poll(false);
        $held->release();
        self::assertCount(3, $this->methods(), 'a poll already running elsewhere is left alone');
    }

    public function test_a_site_behind_a_proxy_left_on_a_webhook_drops_it_and_reads_its_messages(): void
    {
        $bot = $this->bot();
        $conflict = new Response(
            409,
            [],
            (string) json_encode([
                'ok' => false,
                'error_code' => 409,
                'description' => "Conflict: can't use getUpdates method while webhook is active; use deleteWebhook to delete the webhook first",
            ]),
        );
        $batch = new Response(200, [], (string) json_encode(['ok' => true, 'result' => [$this->message('/online')]]));
        $this->mock->append(self::ok(), $conflict, self::ok(), $batch, self::ok());
        config()->set('app.telegram_updates', 'webhook');
        config()->set('app.telegram_proxy', 'socks5h://127.0.0.1:1080');

        try {
            $bot->poll(false);
        } finally {
            config()->set('app.telegram_proxy', '');
        }

        self::assertSame(
            ['deleteWebhook', 'getUpdates', 'deleteWebhook', 'getUpdates', 'sendRichMessage'],
            $this->methods(),
        );
        self::assertSame('polling', config('app.telegram_updates'));
    }

    public function test_plain_text_outside_a_form_is_answered_with_the_main_commands(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->message('hi'));

        $blocks = $this->body(0)['rich_message']['blocks'];
        self::assertSame(__('bots.telegram.not_understood'), $blocks[0]['text']);
        $data = array_column(array_merge(...array_column(array_slice($blocks, 1), 'buttons')), 'callback_data');
        self::assertContains(BotCallback::encode('help', BotCallback::RUN), $data);
        self::assertContains(BotCallback::encode('online', BotCallback::RUN), $data);
        self::assertNotContains(BotCallback::encode('tgstaff', BotCallback::RUN), $data);
    }

    public function test_a_missing_required_option_is_asked_and_picked_from_matches(): void
    {
        $bot = $this->bot(...array_fill(0, 7, self::ok()));

        $bot->handle($this->message('/tgpick'));
        self::assertTrue($this->body(0)['reply_markup']['force_reply'], 'the player is asked first');

        $bot->handle($this->message('zz'));
        self::assertStringContainsString(strtr(__('bots.form.none'), [
            ':typed' => 'zz',
        ]), $this->body(1)['text'], 'nothing found asks again');

        $bot->handle($this->message('va'));
        $keyboard = $this->body(2)['reply_markup']['inline_keyboard'];
        self::assertSame(['Vasya', 'Vanya'], array_column(array_merge(...array_slice($keyboard, 0, -1)), 'text'));
        self::assertSame([__('bots.form.again'), __('bots.form.cancel')], array_column(end($keyboard), 'text'));

        $bot->handle($this->press($keyboard[1][0]['callback_data'], 80));
        self::assertSame(['answerCallbackQuery', 'editMessageText', 'sendMessage'], array_slice($this->methods(), 3));
        self::assertNull(FakePickCommand::$last, 'the note is asked before the command runs');
        self::assertTrue($this->body(5)['reply_markup']['force_reply']);

        $bot->handle($this->message('ok'));
        $last = self::picked();
        self::assertSame(['player' => '8', 'note' => 'ok'], $last?->args);
        self::assertNull($last?->button);
    }

    public function test_text_after_the_command_is_matched_at_once(): void
    {
        $bot = $this->bot(self::ok());

        $bot->handle($this->message('/tgpick pet'));

        self::assertSame(['sendMessage'], $this->methods());
        self::assertSame('Petya', $this->body(0)['reply_markup']['inline_keyboard'][0][0]['text']);
    }

    public function test_help_shows_staff_commands_apart_and_only_to_staff(): void
    {
        $bot = $this->bot(self::ok(), self::ok());
        $user = User::query()->fetchOne();
        self::assertInstanceOf(User::class, $user);
        TelegramLinks::link((int) $user->id, (string) self::USER, null);

        $bot->handle($this->message('/help'));
        FakeStaffCommand::$serves = true;
        $bot->handle($this->message('/help'));

        $texts = static fn(array $body): string => (string) json_encode($body['rich_message'], JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('/tgstaff', $texts($this->body(0)));
        self::assertStringContainsString('/tgstaff', $texts($this->body(1)));
        self::assertStringContainsString(__('bots.help.staff'), $texts($this->body(1)));
        self::assertStringContainsString('/tgpick', $texts($this->body(1)));
    }

    public function test_a_renamed_command_answers_to_its_new_name_and_a_switched_off_one_is_gone(): void
    {
        $bot = $this->bot(self::ok(), self::ok(), self::ok(), self::ok(), self::ok(), self::ok());
        config()->set('bots.commands', [
            'online' => ['name' => 'who', 'description' => ['en' => 'Who is in', 'ru' => 'Кто в игре']],
            'tgpick' => ['enabled' => false],
        ]);

        $bot->handle($this->message('/who'));
        $bot->handle($this->message('/online'));
        $bot->handle($this->message('/tgpick'));
        $bot->handle($this->press('b:online:run', 9));
        $bot->handle($this->message('/help'));

        self::assertSame(
            [
                'sendRichMessage',
                'sendRichMessage',
                'sendRichMessage',
                'answerCallbackQuery',
                'sendRichMessage',
                'sendRichMessage',
            ],
            $this->methods(),
        );
        $text = fn(int $i): string => (string) json_encode($this->body($i)['rich_message'], JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString(__('bots.errors.unknown'), $text(0), 'the new name runs it');
        self::assertSame(__('bots.errors.unknown'), $this->body(1)['rich_message']['blocks'][0]['text']);
        self::assertSame(__('bots.errors.unknown'), $this->body(2)['rich_message']['blocks'][0]['text']);
        self::assertStringNotContainsString(__('bots.errors.unknown'), $text(4), 'a button sent before still works');
        self::assertStringContainsString('/who', $text(5));
        self::assertStringNotContainsString('/online', $text(5));
        self::assertStringNotContainsString('/tgpick', $text(5));
    }

    public function test_the_menu_carries_the_own_names_and_leaves_switched_off_commands_out(): void
    {
        $this->bot(self::ok());
        config()->set('bots.commands', [
            'online' => ['name' => 'who', 'description' => ['en' => 'Who is in', 'ru' => 'Who is in']],
            'tgpick' => ['enabled' => false],
            'me' => ['platforms' => ['discord']],
        ]);

        ( new TelegramSetup($this->client, new BotCommands($this->registry)) )->syncCommands('Link');

        $menu = array_column($this->body(0)['commands'], 'description', 'command');
        self::assertSame('Who is in', $menu['who']);
        self::assertArrayNotHasKey('online', $menu);
        self::assertArrayNotHasKey('tgpick', $menu);
        self::assertArrayNotHasKey('me', $menu, 'Discord only');
    }

    public function test_the_container_builds_what_the_webhook_and_the_cron_task_ask_for(): void
    {
        $this->bot();

        self::assertInstanceOf(TelegramUpdates::class, app(TelegramUpdates::class));
        self::assertInstanceOf(TelegramSetup::class, app(TelegramSetup::class));
    }

    private function bot(Response ...$answers): TelegramUpdates
    {
        $app = $this->bootApp('/');
        $this->db = $app->get(DatabaseConnection::class)->getDbal()->database();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db->begin();
        // No game server is asked over the network.
        $this->db->update('servers', ['enabled' => false])->run();

        $config = $app->get(ConfigurationService::class);
        $config->set('app.telegram_bot_token', self::TOKEN);
        $config->set('app.telegram_bot_username', 'site_bot');
        cache()->delete('telegram.rich.unsupported');
        cache()->delete('telegram.form.' . self::USER . '.' . self::USER);

        FakeFormCommand::$last = null;
        $this->updateId = random_int(1, PHP_INT_MAX >> 8);
        $this->registry = $app->get(SurfaceRegistry::class);
        $this->registry->add(SurfaceKeys::BOT_COMMAND, new FakeFormCommand());
        $this->registry->add(SurfaceKeys::BOT_COMMAND, new FakeGrantCommand());
        FakeGrantCommand::$last = null;
        $this->registry->add(SurfaceKeys::BOT_COMMAND, new FakePickCommand());
        $this->registry->add(SurfaceKeys::BOT_COMMAND, new FakeStaffCommand());
        FakePickCommand::$last = null;
        FakeStaffCommand::$serves = false;

        $this->mock = new MockHandler(array_values($answers));
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));
        $this->client = new Client(['handler' => $stack]);

        return new TelegramUpdates(new TelegramLinks(), new BotCommands($this->registry), $this->client);
    }

    private static function picked(): ?\Flute\Core\Bots\Values\BotRequest
    {
        return FakePickCommand::$last;
    }

    private static function ok(): Response
    {
        return new Response(200, [], '{"ok":true,"result":{"message_id":1}}');
    }

    private static function error(int $status, string $description): Response
    {
        return new Response(
            $status,
            [],
            (string) json_encode([
                'ok' => false,
                'error_code' => $status,
                'description' => $description,
            ]),
        );
    }

    /** @return list<string> */
    private function methods(): array
    {
        return array_map(static fn(array $entry): string => basename(
            $entry['request']->getUri()->getPath(),
        ), $this->history);
    }

    /** @return array<string, mixed> */
    private function body(int $index): array
    {
        return json_decode((string) $this->history[$index]['request']->getBody(), true);
    }

    /** @return array<string, mixed> */
    private function message(string $text, int $chat = self::USER): array
    {
        return [
            'update_id' => $this->updateId++,
            'message' => [
                'message_id' => 5,
                'chat' => ['id' => $chat, 'type' => $chat === self::USER ? 'private' : 'supergroup'],
                'from' => ['id' => self::USER, 'is_bot' => false, 'username' => 'alice'],
                'text' => $text,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function press(string $data, int $messageId): array
    {
        return [
            'update_id' => $this->updateId++,
            'callback_query' => [
                'id' => 'cb-1',
                'from' => ['id' => self::USER, 'is_bot' => false],
                'data' => $data,
                'message' => ['message_id' => $messageId, 'chat' => ['id' => self::USER, 'type' => 'private']],
            ],
        ];
    }
}
