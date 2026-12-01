<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Database\Entities\TelegramChat;
use Flute\Core\Database\Entities\User;
use Flute\Core\Resilience\Locks;

/**
 * One-click linking: a single-use code bound to a user, sent as `t.me/<bot>?start=<code>`; the bot stores the chat on Start.
 *
 * A new code revokes the previous one; the user-side key tells «clicked Connect, never pressed Start» apart from «never tried».
 */
final class TelegramLinks
{
    public const TTL = 900;

    private const CODE = 'telegram.link.code.';

    private const USER = 'telegram.link.user.';

    public function __construct(
        private readonly ?CacheInterface $cache = null,
    ) {
    }

    public function issue(int $userId, ?int $now = null): string
    {
        $expires = ( $now ?? time() ) + self::TTL;
        $previous = $this->store()->get(self::USER . $userId);
        if (is_array($previous) && is_string($previous['code'] ?? null)) {
            $this->store()->delete(self::CODE . $previous['code']);
        }

        $code = bin2hex(random_bytes(12));
        $this->store()->set(self::CODE . $code, ['user' => $userId, 'expires' => $expires], self::TTL);
        $this->store()->set(self::USER . $userId, ['code' => $code, 'expires' => $expires], self::TTL);

        return $code;
    }

    /** The owner of a live code, burning it; null for an unknown, used or expired code. */
    public function consume(string $code, ?int $now = null): ?int
    {
        if (preg_match('/^[a-f0-9]{24}$/', $code) !== 1) {
            return null;
        }

        $entry = $this->store()->get(self::CODE . $code);
        if (
            !is_array($entry)
            || !is_int($entry['user'] ?? null)
            || Locks::acquire(self::CODE . $code, self::TTL) === null
        ) {
            return null;
        }
        $this->store()->delete(self::CODE . $code);

        $this->store()->delete(self::USER . $entry['user']);

        return (int) ( $entry['expires'] ?? 0 ) >= ( $now ?? time() ) ? $entry['user'] : null;
    }

    /** A code was issued and has not been used yet: the user opened the bot but did not press Start. */
    public function pending(int $userId, ?int $now = null): bool
    {
        $entry = $this->store()->get(self::USER . $userId);

        return is_array($entry) && (int) ( $entry['expires'] ?? 0 ) >= ( $now ?? time() );
    }

    public static function deepLink(string $bot, string $code): string
    {
        return 'https://t.me/' . rawurlencode(ltrim($bot, '@')) . '?start=' . $code;
    }

    public static function chatFor(User|int $user): ?TelegramChat
    {
        return TelegramChat::findOne(['user_id' => $user instanceof User ? $user->id : $user]);
    }

    public static function link(int $userId, string $chatId, ?string $username): bool
    {
        $taken = TelegramChat::findOne(['chat_id' => $chatId]);
        if ($taken !== null && $taken->user_id !== $userId) {
            return false;
        }

        $chat = self::chatFor($userId) ?? new TelegramChat();
        $chat->user_id = $userId;
        $chat->chat_id = $chatId;
        $chat->username = $username !== null && $username !== '' ? mb_substr($username, 0, 64) : null;

        try {
            $chat->saveOrFail();
        } catch (ConstrainException) {
            return false;
        }

        return true;
    }

    public static function unlink(int $userId): void
    {
        self::chatFor($userId)?->delete();
    }

    private function store(): CacheInterface
    {
        return $this->cache ?? cache();
    }
}
