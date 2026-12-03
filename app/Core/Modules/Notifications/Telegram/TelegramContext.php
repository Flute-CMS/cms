<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

/** Where an update came from, and so where and how its answer may go. */
final class TelegramContext
{
    /**
     * @param string $userId the sender; also the id of their private chat with the bot
     * @param bool $public a group or a channel: others read what is sent there
     * @param ?string $callbackId set when a button was pressed
     * @param ?int $messageId the message the pressed button sits on
     * @param int|string|null $ephemeralId `ephemeral_message_id` of the incoming command, or of the pressed message
     */
    public function __construct(
        public readonly string $chatId,
        public readonly string $userId,
        public readonly bool $public = false,
        public readonly ?string $callbackId = null,
        public readonly ?int $messageId = null,
        public readonly int|string|null $ephemeralId = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $message a Message, the one a button sits on when `$callback` is given
     * @param ?array<array-key, mixed> $callback the CallbackQuery
     */
    public static function from(array $message, ?array $callback = null): ?self
    {
        $chat = $message['chat']['id'] ?? null;
        $from = ( $callback ?? $message )['from'] ?? null;
        $user = is_array($from) ? $from['id'] ?? null : null;
        if (
            !self::id($chat)
            || !self::id($user)
            || !is_array($from)
            || ( $from['is_bot'] ?? false ) === true
            || (int) $user <= 0
        ) {
            return null;
        }

        $messageId = $message['message_id'] ?? null;
        $ephemeral = $message['ephemeral_message_id'] ?? null;
        $callbackId = $callback['id'] ?? null;

        return new self(
            chatId: (string) $chat,
            userId: (string) $user,
            public: ( $message['chat']['type'] ?? null ) !== 'private',
            callbackId: is_string($callbackId) && $callbackId !== '' ? $callbackId : null,
            messageId: $callback !== null && is_int($messageId) ? $messageId : null,
            ephemeralId: is_int($ephemeral) || is_string($ephemeral) && $ephemeral !== '' ? $ephemeral : null,
        );
    }

    /** The sender's private chat with the bot. */
    public function direct(): self
    {
        return new self($this->userId, $this->userId);
    }

    private static function id(mixed $id): bool
    {
        return ( is_int($id) || is_string($id) ) && preg_match('/\A-?\d{1,20}\z/', (string) $id) === 1;
    }
}
