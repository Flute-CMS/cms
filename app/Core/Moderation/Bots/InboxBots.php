<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Bots;

use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordChannel;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Modules\Notifications\Telegram\TelegramBotApi;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Modules\Notifications\Telegram\TelegramReplies;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Queue\QueueService;
use Throwable;

/**
 * An urgent queue record in the private chat of every staff member who linked Telegram or Discord, with
 * its actions as buttons ({@see InboxCommand}). A messenger that fails is logged and skipped.
 */
final class InboxBots
{
    public function __construct(
        private readonly SocialAccounts $accounts,
    ) {
    }

    /**
     * Queued, so the request that announced the record (a payer's «I paid») does not wait for the
     * messengers; the queue's own retries and dead letters apply.
     *
     * @param list<int> $userIds holders of the queue's permission
     */
    public function relay(string $source, InboxItem $item, string $queue, array $userIds): void
    {
        if ($userIds === [] || !self::anyBot()) {
            return;
        }

        $image = null;
        foreach ($item->evidence as $evidence) {
            if ($evidence->kind === Evidence::IMAGE && $evidence->url !== null) {
                $image ??= $evidence->url;
            }
        }
        $actions = [];
        foreach ($item->actions as $action) {
            if ($action->runs() && !$action->elevated) {
                $actions[] = ['id' => $action->id, 'label' => $action->label, 'variant' => $action->variant];
            }
        }

        app(QueueService::class)->push(InboxBotsJob::class, [
            'source' => $source,
            'queue' => $queue,
            'users' => array_values($userIds),
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'author' => $item->author,
                'object' => $item->object,
                'urgent' => $item->urgent,
                'facts' => $item->facts,
                'image' => $image,
                'actions' => $actions,
            ],
        ]);
    }

    /** @param array<string, mixed> $payload what {@see relay()} queued */
    public function deliver(array $payload): void
    {
        $data = (array) ( $payload['item'] ?? [] );
        $item = new InboxItem(
            (string) ( $data['id'] ?? '' ),
            (string) ( $data['title'] ?? '' ),
            is_string($data['author'] ?? null) ? $data['author'] : null,
            is_string($data['object'] ?? null) ? $data['object'] : null,
            urgent: (bool) ( $data['urgent'] ?? false ),
            actions: array_map(
                static fn(array $a): QuickAction => new QuickAction(
                    (string) $a['id'],
                    (string) $a['label'],
                    '',
                    (string) ( $a['variant'] ?? 'default' ),
                ),
                array_values(array_filter((array) ( $data['actions'] ?? [] ), is_array(...))),
            ),
            facts: array_map(static fn(array $f): array => [
                'label' => (string) ( $f['label'] ?? '' ),
                'value' => (string) ( $f['value'] ?? '' ),
            ], array_values(array_filter((array) ( $data['facts'] ?? [] ), is_array(...)))),
            evidence: is_string($data['image'] ?? null) ? [Evidence::image($data['image'])] : [],
        );
        $this->send(
            (string) ( $payload['source'] ?? '' ),
            $item,
            (string) ( $payload['queue'] ?? '' ),
            array_values(array_map(intval(...), (array) ( $payload['users'] ?? [] ))),
        );
    }

    private static function anyBot(): bool
    {
        return trim((string) config('app.telegram_bot_token', '')) !== '' || DiscordApi::settings()['token'] !== '';
    }

    /** @param list<int> $userIds */
    private function send(string $source, InboxItem $item, string $queue, array $userIds): void
    {
        $card = InboxCommand::card($source, $item, $queue);
        $telegram = trim((string) config('app.telegram_bot_token', '')) !== ''
            ? new TelegramReplies(TelegramBotApi::configured())
            : null;
        $discord = DiscordApi::settings()['token'] !== '' ? DiscordApi::configured() : null;

        foreach ($userIds as $userId) {
            $chat = $telegram !== null ? TelegramLinks::chatFor($userId) : null;
            if ($telegram !== null && $chat !== null) {
                $this->attempt('telegram', static fn() => $telegram->push(
                    (string) $chat->chat_id,
                    $card,
                    InboxCommand::NAME,
                ));
            }

            $user = $discord !== null ? User::findByPK($userId) : null;
            $recipient = $user !== null ? $this->accounts->externalId($user, DiscordApi::PROVIDER) : null;
            if ($discord !== null && $recipient !== null) {
                $this->attempt('discord', static fn() => DiscordChannel::push(
                    $discord,
                    $recipient,
                    $card,
                    InboxCommand::NAME,
                ));
            }
        }
    }

    private function attempt(string $platform, callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            logs()->warning('Inbox record not pushed to a bot', ['platform' => $platform, 'error' => $e::class]);
        }
    }
}
