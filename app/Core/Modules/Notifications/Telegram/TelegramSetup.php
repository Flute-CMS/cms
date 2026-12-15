<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\TelegramChat;
use Flute\Core\Database\Entities\User;
use GuzzleHttp\ClientInterface;

/**
 * Connects the site bot: checks the token (getMe), stores it with a webhook secret, then configures the bot.
 * Updates come by webhook only on public HTTPS, otherwise by cron polling. The token is never rendered back.
 */
final class TelegramSetup
{
    public const WEBHOOK_PATH = '/telegram/webhook';

    private const STAFF_CHATS = 'telegram.commands.staff_chats';

    public function __construct(
        private readonly ?ClientInterface $client = null,
        private readonly ?BotCommands $commands = null,
    ) {
    }

    /**
     * @return array{id: int, username: string, name: string}
     * @throws TelegramApiException
     */
    public function connect(string $token): array
    {
        $bot = ( new TelegramBotApi(trim($token), $this->client) )->getMe();

        config()->set('app.telegram_bot_token', trim($token));
        config()->set('app.telegram_bot_username', $bot['username']);
        config()->set('app.telegram_webhook_secret', bin2hex(random_bytes(24)));
        config()->set('app.telegram_updates', '');
        config()->saveOne('app');

        return $bot;
    }

    /**
     * Idempotent: safe to run again from "Check".
     *
     * @return array{profile: ?string, updates: string, webhook_error: ?string, webhook_lag: ?string}
     * @throws TelegramApiException when the bot itself is unreachable
     */
    public function configure(string $siteName, string $description, string $command): array
    {
        $api = TelegramBotApi::configured($this->client);
        $api->getMe();

        $profile = null;
        try {
            $api->call('setMyDescription', ['description' => mb_substr($description, 0, 512)]);
            $api->call('setMyShortDescription', ['short_description' => mb_substr($siteName, 0, 120)]);
            $this->syncCommands($command);
        } catch (TelegramApiException $e) {
            $profile = $e->getMessage();
        }

        $url = (string) url(self::WEBHOOK_PATH);
        $webhookError = null;
        $mode = 'polling';
        // A site that reaches Telegram only through a proxy is usually just as unreachable for Telegram's webhook calls.
        if (self::isPublicHttps($url) && config('app.telegram_proxy', '') === '') {
            try {
                $api->call('setWebhook', [
                    'url' => $url,
                    'secret_token' => (string) config('app.telegram_webhook_secret', ''),
                    'allowed_updates' => TelegramUpdates::ALLOWED,
                ]);
                $mode = 'webhook';
            } catch (TelegramApiException $e) {
                $webhookError = $e->getMessage();
            }
        }
        if ($mode === 'polling') {
            // getUpdates is refused while a webhook is set.
            $api->call('deleteWebhook');
        }

        config()->set('app.telegram_updates', $mode);
        config()->saveOne('app');

        return [
            'profile' => $profile,
            'updates' => $mode,
            'webhook_error' => $webhookError,
            'webhook_lag' => $mode === 'webhook' ? self::webhookLag($api) : null,
        ];
    }

    /**
     * Telegram's last failure to deliver to the webhook within the hour, else null.
     * It retries such an update later and later, so the bot answers minutes or an hour late.
     */
    private static function webhookLag(TelegramBotApi $api): ?string
    {
        try {
            $info = $api->call('getWebhookInfo');
        } catch (TelegramApiException) {
            return null;
        }
        $at = is_array($info) && is_int($info['last_error_date'] ?? null) ? $info['last_error_date'] : 0;

        return $at > ( time() - 3600 ) ? trim((string) ( $info['last_error_message'] ?? '' )) : null;
    }

    /**
     * Each staff chat gets its own menu with staff's commands; a chat that lost them goes back to the common one.
     *
     * @param string $start description of /start
     * @return int how many commands the common menu now lists
     * @throws TelegramApiException
     */
    public function syncCommands(string $start): int
    {
        $commands = $this->menu(null, $start);
        $this->setMenu($commands);

        $staffChats = [];
        // ponytail: one check per linked chat; batch by role once sites link thousands of chats.
        foreach (TelegramChat::findAll() as $chat) {
            $user = User::findByPK($chat->user_id);
            try {
                if ($user instanceof User && $this->syncChat($chat->chat_id, $user)) {
                    $staffChats[] = $chat->chat_id;
                }
            } catch (TelegramApiException $e) {
                // A chat that blocked the bot must not stop the others.
                logs()->warning('Telegram staff commands were not set for a chat: ' . $e->reason);
            }
        }
        cache()->set(self::STAFF_CHATS, $staffChats);

        return count($commands);
    }

    /**
     * @return bool whether the chat now has a staff menu of its own
     * @throws TelegramApiException
     */
    public function syncChat(string $chatId, User $user): bool
    {
        $scope = ['type' => 'chat', 'chat_id' => $chatId];
        $commands = BotCommands::actingAs($user, fn(): array => $this->menu($user));
        if (count($commands) > count($this->menu(null))) {
            $this->setMenu($commands, $scope);

            return true;
        }

        $known = cache()->get(self::STAFF_CHATS, []);
        if (is_array($known) && in_array($chatId, $known, true)) {
            TelegramBotApi::configured($this->client)->call('deleteMyCommands', ['scope' => $scope]);
        }

        return false;
    }

    /** @return list<array<string, mixed>> */
    private function menu(?User $user, string $start = ''): array
    {
        $start = $start !== '' ? $start : __('profile.telegram.bot.command');
        $commands = [['command' => 'start', 'description' => mb_substr($start, 0, 256)]];
        $all = $this->commands ?? app(BotCommands::class);
        foreach ($all->listed(BotRequest::TELEGRAM) as $command) {
            $found = $all->find($command['key'], BotRequest::TELEGRAM);
            $shown = $user === null ? !$command['staff'] : $found !== null && BotCommands::allows($found, $user);
            if ($command['name'] === 'start' || !$shown) {
                continue;
            }
            $commands[] =
                ['command' => $command['name'], 'description' => $command['description'] ?: $command['name']]
                + ( $command['private'] ? ['is_ephemeral' => true] : [] );
        }

        return $commands;
    }

    /**
     * @param list<array<string, mixed>> $commands
     * @param ?array<string, mixed> $scope
     * @throws TelegramApiException
     */
    private function setMenu(array $commands, ?array $scope = null): void
    {
        $api = TelegramBotApi::configured($this->client);
        $scoped = $scope === null ? [] : ['scope' => $scope];

        try {
            $api->call('setMyCommands', ['commands' => $commands] + $scoped);
        } catch (TelegramApiException $e) {
            if ($e->status !== 400) {
                throw $e;
            }
            // A Bot API server older than ephemeral commands refuses the unknown field.
            $api->call('setMyCommands', ['commands' => array_map(
                static fn(array $command): array => array_diff_key($command, ['is_ephemeral' => true]),
                $commands,
            )] + $scoped);
        }
    }

    public function disconnect(): void
    {
        if (config('app.telegram_updates') === 'webhook') {
            try {
                TelegramBotApi::configured($this->client)->call('deleteWebhook');
            } catch (TelegramApiException $e) {
                logs()->warning('Telegram deleteWebhook on disconnect failed: ' . $e->reason);
            }
        }

        foreach ([
            'telegram_bot_token',
            'telegram_bot_username',
            'telegram_webhook_secret',
            'telegram_updates',
        ] as $key) {
            config()->set('app.' . $key, '');
        }
        config()->saveOne('app');
    }

    /** Telegram only delivers webhooks to public HTTPS hosts. */
    public static function isPublicHttps(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (( $parts['scheme'] ?? '' ) !== 'https' || $host === '') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return (
                filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            );
        }

        return (
            str_contains($host, '.')
            && preg_match('/(^|\.)(localhost|local|test|lan|internal|example|invalid)$/', $host) !== 1
        );
    }
}
