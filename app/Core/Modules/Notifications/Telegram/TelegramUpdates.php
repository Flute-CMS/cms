<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Commands\HelpCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Resilience\Locks;
use GuzzleHttp\ClientInterface;
use Throwable;

/**
 * `/start` links a private chat with a one-time code; other commands, buttons and form answers go to the shared bot commands.
 * Updates come by webhook, or by `poll()` from cron when the site is not on public HTTPS.
 */
final class TelegramUpdates
{
    public const ALLOWED = ['message', 'callback_query'];

    private const OFFSET = 'telegram.updates.offset';

    /** Telegram repeats a webhook it got no answer to, and two pollers may read one batch. */
    private const SEEN = 'telegram.update.';

    private const SEEN_TTL = 900;

    /** A form may ask for another form; this many in a row is a command calling itself. */
    private const MAX_FORMS = 3;

    /** Cache key prefix of a sender's calls in one minute of the clock: `<prefix><sender id>.<minute>`. */
    public const RATE = 'bots.telegram.rate.';

    private const PER_MINUTE = 20;

    public function __construct(
        private readonly TelegramLinks $links = new TelegramLinks(),
        private readonly ?BotCommands $commands = null,
        private readonly ?ClientInterface $client = null,
    ) {
    }

    /**
     * `/start [code]` from a private chat, else null.
     *
     * @param array<array-key, mixed> $update
     * @return array{chat: string, code: string, username: ?string}|null
     */
    public static function parseStart(array $update): ?array
    {
        $message = $update['message'] ?? null;
        if (!is_array($message) || ( $message['chat']['type'] ?? null ) !== 'private') {
            return null;
        }

        $chat = $message['chat']['id'] ?? null;
        $text = is_string($message['text'] ?? null) ? trim($message['text']) : '';
        if (!is_int($chat) && !is_string($chat) || preg_match('/^\d{1,20}$/', (string) $chat) !== 1) {
            return null;
        }
        /** @var array<int, string> $m */
        $m = [];
        if (preg_match('~^/start(?:@\w+)?(?:\s+(\S+))?$~', $text, $m) !== 1) {
            return null;
        }

        $username = $message['from']['username'] ?? null;

        return [
            'chat' => (string) $chat,
            'code' => $m[1] ?? '',
            'username' => is_string($username) ? $username : null,
        ];
    }

    public static function verifySecret(?string $header, string $secret): bool
    {
        return $secret !== '' && is_string($header) && hash_equals($secret, $header);
    }

    /** @param array<array-key, mixed> $update */
    public function handle(array $update): void
    {
        if (!self::fresh($update) || !self::withinBudget($update)) {
            return;
        }

        $start = self::parseStart($update);
        if ($start === null) {
            $this->command($update);

            return;
        }

        $ctx = new TelegramContext($start['chat'], $start['chat']);
        $this->forms()->forget($ctx);
        $this->replies()->send(
            $ctx,
            ( new TelegramStart($this->links, $this->commands(), $this->client) )->answer($start),
            'help',
        );
    }

    /** @param array<array-key, mixed> $update */
    private function command(array $update): void
    {
        $callback = $update['callback_query'] ?? null;
        if (is_array($callback)) {
            $this->pressed($callback);

            return;
        }

        $message = $update['message'] ?? null;
        $text = is_array($message) && is_string($message['text'] ?? null) ? trim($message['text']) : '';
        $ctx = is_array($message) ? TelegramContext::from($message) : null;
        if ($ctx === null || $text === '') {
            return;
        }

        /** @var array<int, string> $m */
        $m = [];
        if (preg_match('~\A/([A-Za-z0-9_]{1,32})(?:@(\w+))?(?:\s+(.+))?\z~su', $text, $m) !== 1) {
            if ($ctx->public) {
                return;
            }
            if ($this->forms()->waiting($ctx)) {
                $this->finish($ctx, $this->forms()->answer($ctx, $text));

                return;
            }
            $request = new BotRequest(BotRequest::TELEGRAM, TelegramOptions::userOf($ctx->userId), $ctx->userId);
            $this->replies()->send(
                $ctx,
                HelpCommand::welcome($request, '', __('bots.telegram.not_understood')),
                'help',
            );

            return;
        }

        $name = strtolower($m[1]);
        if (( $m[2] ?? '' ) !== '' && strcasecmp($m[2], TelegramNotifier::botUsername()) !== 0) {
            return;
        }

        if (!$ctx->public && $this->forms()->waiting($ctx)) {
            $this->forms()->forget($ctx);
            if ($name === 'cancel') {
                $this->replies()->send($ctx, BotReply::make('', __('bots.form.cancelled')), $name);

                return;
            }
        }

        $name = $this->commands()->keyOf($name, BotRequest::TELEGRAM) ?? '';
        $command = $this->commands()->find($name, BotRequest::TELEGRAM);
        if ($command === null && $ctx->public) {
            // Groups are full of other bots' commands.
            return;
        }

        try {
            $first = $command?->options()[0] ?? null;
        } catch (Throwable $e) {
            logs()->warning('Bot command options failed: ' . $e->getMessage(), ['command' => $name]);
            $first = null;
        }
        $rest = trim($m[3] ?? '');
        $this->run($ctx, $name, $first !== null && $rest !== '' ? [$first->name => $rest] : []);
    }

    /** @param array<array-key, mixed> $callback */
    private function pressed(array $callback): void
    {
        $message = $callback['message'] ?? null;
        $ctx = is_array($message) ? TelegramContext::from($message, $callback) : null;
        $id = $callback['id'] ?? null;
        if (!is_string($id) || $id === '') {
            return;
        }

        $data = is_string($callback['data'] ?? null) ? BotCallback::decode($callback['data']) : null;

        try {
            $this->api()->call('answerCallbackQuery', ['callback_query_id' => $id]
            + ( $data === null ? ['text' => __('bots.errors.expired')] : [] ));
        } catch (TelegramApiException $e) {
            // Answering only stops the button's spinner; the press itself is still served.
            logs()->debug('Telegram answerCallbackQuery failed: ' . $e->reason);
        }

        if ($data === null || $ctx === null) {
            return;
        }

        if (in_array($data['button'], TelegramForms::BUTTONS, true)) {
            if (!$ctx->public) {
                $this->finish($ctx, $this->forms()->press($ctx, $data['button'], $data['args']));
            }

            return;
        }

        $this->run($ctx, $data['command'], $data['args'], $data['button']);
    }

    /** @param ?array{command: string, button: string, args: array<string, string>} $call a finished form */
    private function finish(TelegramContext $ctx, ?array $call, int $depth = 1): void
    {
        if ($call !== null) {
            $button = $call['button'] === BotCallback::RUN ? null : $call['button'];
            $this->run($ctx->direct(), $call['command'], $call['args'], $button, $depth);
        }
    }

    /** @param array<string, string> $args */
    private function run(TelegramContext $ctx, string $name, array $args, ?string $button = null, int $depth = 0): void
    {
        if ($button === null && $this->askOptions($ctx, $name, $args, $depth)) {
            return;
        }

        $reply = $this->commands()->run(new BotRequest(
            platform: BotRequest::TELEGRAM,
            user: TelegramOptions::userOf($ctx->userId),
            externalId: $ctx->userId,
            name: $name,
            args: $args,
            button: $button,
            public: $ctx->public,
        ));

        if ($reply->form === []) {
            $this->replies()->send($ctx, $reply, $name);

            return;
        }
        $this->openForm($ctx, $name, $reply, $depth);
    }

    /** @param array<string, string> $args */
    private function askOptions(TelegramContext $ctx, string $name, array $args, int $depth): bool
    {
        $asked = $this->options()->ask($ctx, $name, $args);
        if ($asked instanceof BotReply) {
            $this->replies()->send($ctx, $asked, $name);
        } elseif ($asked !== null) {
            $this->openForm($ctx, $name, $asked['form'], $depth, $asked['complete'], $asked['typed']);
        }

        return $asked !== null;
    }

    /** @param list<string> $complete */
    private function openForm(
        TelegramContext $ctx,
        string $name,
        BotReply $reply,
        int $depth,
        array $complete = [],
        ?string $typed = null,
    ): void {
        if ($depth >= self::MAX_FORMS) {
            $this->replies()->send($ctx, BotReply::make('', __('bots.errors.failed'))->private(), $name);

            return;
        }

        try {
            $call = $this->forms()->open($ctx->direct(), $name, $reply, $complete, $typed);
        } catch (TelegramApiException $e) {
            if ($e->reason === TelegramApiException::NETWORK) {
                throw $e;
            }
            $this->replies()->send($ctx, BotReply::make('', __('bots.telegram.open_private'))->private(), $name);

            return;
        }

        if ($call !== null) {
            $this->finish($ctx, $call, $depth + 1);
        } elseif ($ctx->public) {
            $this->replies()->send($ctx, BotReply::make('', __('bots.telegram.form_in_private')), $name);
        }
    }

    private function commands(): BotCommands
    {
        return $this->commands ?? app(BotCommands::class);
    }

    private function api(): TelegramBotApi
    {
        return TelegramBotApi::configured($this->client);
    }

    private function replies(): TelegramReplies
    {
        return new TelegramReplies($this->api());
    }

    private function forms(): TelegramForms
    {
        return new TelegramForms($this->api(), $this->options()->suggest(...));
    }

    private function options(): TelegramOptions
    {
        return new TelegramOptions($this->commands());
    }

    /** @param array<array-key, mixed> $update */
    private static function withinBudget(array $update): bool
    {
        $message = $update['message'] ?? null;
        $text = is_array($message) && is_string($message['text'] ?? null) ? $message['text'] : '';
        // Group chatter the bot ignores spends nothing.
        if (is_array($message) && ( $message['chat']['type'] ?? '' ) !== 'private' && !str_starts_with($text, '/')) {
            return true;
        }

        $from = $update['message']['from']['id'] ?? $update['callback_query']['from']['id'] ?? null;
        if (!is_int($from) && !is_string($from)) {
            return true;
        }
        // Ticking a checklist or turning its page only redraws the caller's own form.
        $data = $update['callback_query']['data'] ?? null;
        if (is_string($data) && in_array(BotCallback::decode($data)['button'] ?? null, TelegramForms::REDRAWS, true)) {
            return true;
        }

        $key = self::RATE . $from . '.' . intdiv(time(), 60);
        $count = (int) cache()->get($key, 0) + 1;
        cache()->set($key, $count, 120);

        return $count <= self::PER_MINUTE;
    }

    /** @param array<array-key, mixed> $update */
    private static function fresh(array $update): bool
    {
        $id = $update['update_id'] ?? null;
        if (!is_int($id)) {
            return true;
        }

        $key = self::SEEN . $id;
        $first = Locks::once($key, self::SEEN_TTL);
        if ($first !== null) {
            return $first;
        }
        // ponytail: not atomic without Redis; the poll lock keeps one reader, so only a webhook retry races here.
        if (cache()->get($key) !== null) {
            return false;
        }
        cache()->set($key, 1, self::SEEN_TTL);

        return true;
    }

    public function poll(): void
    {
        if (!TelegramNotifier::isConfigured() || config('app.telegram_updates') !== 'polling') {
            return;
        }
        $lock = Locks::acquire('telegram.poll', 120);
        if ($lock === null) {
            return;
        }

        try {
            $updates = $this->api()->call('getUpdates', [
                'offset' => (int) cache()->get(self::OFFSET, 0),
                'timeout' => 0,
                'allowed_updates' => self::ALLOWED,
            ]);

            foreach (is_array($updates) ? $updates : [] as $update) {
                if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
                    continue;
                }
                cache()->set(self::OFFSET, $update['update_id'] + 1);

                try {
                    $this->handle($update);
                } catch (Throwable $e) {
                    logs()->warning('Telegram update failed: ' . $e->getMessage());
                }
            }
        } finally {
            $lock->release();
        }
    }
}
