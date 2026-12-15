<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Database\Support\JsonText;
use Flute\Core\Modules\Notifications\Telegram\TelegramBotApi;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Modules\Notifications\Telegram\TelegramReplies;
use GuzzleHttp\ClientInterface;
use Throwable;

/**
 * Telegram Bot API delivery: the linked chat, else the user's Telegram login (a private chat, once started).
 * Failures are logged, never thrown: a dead bot must not break the notification fan-out.
 */
final class TelegramNotifier
{
    private const MAX_TEXT = 4096;

    public function __construct(
        private readonly ?ClientInterface $client = null,
    ) {
    }

    public static function isConfigured(): bool
    {
        return self::token() !== '';
    }

    public static function botUsername(): string
    {
        return ltrim(trim((string) config('app.telegram_bot_username', '')), '@');
    }

    public static function chatIdFor(User $user): ?string
    {
        try {
            $linked = TelegramLinks::chatFor($user)?->chat_id;
        } catch (Throwable $e) {
            // Table not migrated yet: fall back to the login identity instead of breaking delivery.
            logs()->warning('Telegram chat lookup failed: ' . $e->getMessage());
            $linked = null;
        }
        if ($linked !== null) {
            return $linked;
        }

        return self::chatIdFrom(
            UserSocialNetwork::query()->load('socialNetwork')->where('user_id', $user->id)->fetchAll(),
        );
    }

    /**
     * The account whose Telegram login is this Telegram id: the inverse of {@see chatIdFrom()}.
     * A 1.x link keeps the id in `value`; a sign-in through Telegram's OpenID keeps `sub` there and the id in `additional`.
     */
    public static function loginOwner(string $telegramId): ?User
    {
        if (preg_match('/^\d{1,20}$/', $telegramId) !== 1) {
            return null;
        }

        $db = db();
        $links = UserSocialNetwork::query()
            ->load('user')
            ->load('socialNetwork')
            ->where('user.isTemporary', false)
            ->where('socialNetwork.key', 'Telegram')
            ->where(static fn($q) => $q->where('value', $telegramId)->orWhere(
                JsonText::column($db, 'additional'),
                'like',
                // `%` after the colon: MySQL hands a JSON column back with a space there.
                '%"telegram_id":%' . $telegramId . '%',
            ))
            ->fetchAll();

        foreach ($links as $link) {
            if (self::chatIdFrom([$link]) === $telegramId) {
                return $link->user;
            }
        }

        return null;
    }

    /**
     * @param iterable<UserSocialNetwork> $identities
     */
    public static function chatIdFrom(iterable $identities): ?string
    {
        foreach ($identities as $identity) {
            if (( $identity->socialNetwork->key ?? null ) !== 'Telegram') {
                continue;
            }

            $id = (string) ( $identity->getAdditional()['telegram_id'] ?? $identity->value );

            return preg_match('/^\d{1,20}$/', $id) === 1 ? $id : null;
        }

        return null;
    }

    public static function formatMessage(string $title, string $content): string
    {
        // Only real tags are dropped: strip_tags() would also eat text like "<3".
        $plain = static fn(string $s): string => trim(html_entity_decode(
            (string) preg_replace('~</?[a-z][^>]*>~i', '', $s),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        ));
        $escape = static fn(string $s): string => htmlspecialchars($s, ENT_NOQUOTES, 'UTF-8');

        $title = $plain($title);
        $body = $plain($content);
        $text = $title !== '' ? '<b>' . $escape($title) . '</b>' : '';
        if ($body !== '') {
            $text .= ( $text !== '' ? "\n\n" : '' ) . $escape($body);
        }

        return mb_substr($text, 0, self::MAX_TEXT);
    }

    public function send(string $chatId, string $text): bool
    {
        $token = self::token();
        if ($token === '' || $chatId === '' || $text === '') {
            return false;
        }

        try {
            $response = ( $this->client ?? TelegramBotApi::client() )->request(
                'POST',
                TelegramBotApi::base() . $token . '/sendMessage',
                [
                    'json' => [
                        'chat_id' => $chatId,
                        'text' => $text,
                        'parse_mode' => 'HTML',
                        'disable_web_page_preview' => true,
                    ],
                    'http_errors' => false,
                ],
            );

            $body = json_decode((string) $response->getBody(), true);
            if (is_array($body) && ( $body['ok'] ?? false ) === true) {
                return true;
            }

            logs()->warning('Telegram notification rejected', [
                'status' => $response->getStatusCode(),
                'description' => is_array($body) ? (string) ( $body['description'] ?? '' ) : '',
            ]);
        } catch (Throwable $e) {
            // The bot token is part of the URL — never let it reach the log.
            logs()->warning('Telegram notification failed: ' . str_replace($token, '***', $e->getMessage()));
        }

        return false;
    }

    public function push(string $chatId, BotReply $reply, string $command): bool
    {
        try {
            ( new TelegramReplies(TelegramBotApi::configured($this->client)) )->push($chatId, $reply, $command);

            return true;
        } catch (Throwable $e) {
            logs()->warning('Telegram notification failed: ' . str_replace(self::token(), '***', $e->getMessage()));

            return false;
        }
    }

    private static function token(): string
    {
        return trim((string) config('app.telegram_bot_token', ''));
    }
}
