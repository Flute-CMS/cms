<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\Render\TelegramRenderer;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;

/**
 * Sends a command's answer as a rich message, falling back to HTML; an answer only the caller may see goes ephemeral in groups.
 */
final class TelegramReplies
{
    private const NO_RICH = 'telegram.rich.unsupported';

    private const NO_RICH_TTL = 3600;

    public function __construct(
        private readonly TelegramBotApi $api,
    ) {
    }

    /** @throws TelegramApiException when the answer reached nobody */
    public function send(TelegramContext $ctx, BotReply $reply, string $command): void
    {
        // An ephemeral command, or a button on an ephemeral message: the group never saw the question.
        $forSender = $ctx->public && ( $reply->private || $ctx->ephemeralId !== null );

        if ($reply->replace && $ctx->messageId !== null && !$forSender && $this->redraw($ctx, $reply, $command)) {
            return;
        }

        if (!$forSender) {
            $this->richFirst('sendRichMessage', ['chat_id' => $ctx->chatId], $reply, $command);

            return;
        }

        if ($this->whisper($ctx, $reply, $command)) {
            return;
        }

        try {
            $this->richFirst('sendRichMessage', ['chat_id' => $ctx->userId], $reply, $command);
        } catch (TelegramApiException $e) {
            if ($e->reason !== TelegramApiException::API) {
                throw $e;
            }

            // The caller never started the bot, so it cannot write to them: say only where the answer waits.
            $bot = TelegramNotifier::botUsername();
            $hint = BotReply::make('', __('bots.telegram.open_private'));
            if ($bot !== '') {
                $hint->buttons(BotButton::link(__('bots.telegram.open_bot'), 'https://t.me/' . rawurlencode($bot)));
            }
            $this->api->call('sendMessage', ['chat_id' => $ctx->chatId] + TelegramRenderer::plain($hint, $command));
        }
    }

    /**
     * A message nobody asked for (a record for staff): to one private chat, its buttons calling `$command`.
     *
     * @throws TelegramApiException
     */
    public function push(string $chatId, BotReply $reply, string $command): void
    {
        $this->richFirst('sendRichMessage', ['chat_id' => $chatId], $reply, $command);
    }

    /**
     * Ephemeral only as an answer to a button or an ephemeral command; an older server would drop the parameter and post it for everyone.
     */
    private function whisper(TelegramContext $ctx, BotReply $reply, string $command): bool
    {
        if (
            !$ctx->public
            || $ctx->callbackId === null && $ctx->ephemeralId === null
            || cache()->get(self::NO_RICH) === true
        ) {
            return false;
        }

        $ephemeral = ['receiver_user_id' => (int) $ctx->userId];
        $params = ['chat_id' => $ctx->chatId, 'rich_message' => TelegramRenderer::rich($reply, $command)];
        if ($ctx->callbackId !== null) {
            $ephemeral['callback_query_id'] = $ctx->callbackId;
            if ($reply->replace && $ctx->ephemeralId !== null) {
                $ephemeral['replace_callback_query_message'] = true;
            }
        } else {
            $params['reply_parameters'] = ['ephemeral_message_id' => $ctx->ephemeralId];
        }

        try {
            $this->api->call('sendRichMessage', $params + ['ephemeral_message_parameters' => $ephemeral]);

            return true;
        } catch (TelegramApiException $e) {
            if ($e->reason === TelegramApiException::NETWORK) {
                throw $e;
            }

            return false;
        }
    }

    private function redraw(TelegramContext $ctx, BotReply $reply, string $command): bool
    {
        try {
            $this->richFirst(
                'editMessageText',
                ['chat_id' => $ctx->chatId, 'message_id' => $ctx->messageId],
                $reply,
                $command,
            );

            return true;
        } catch (TelegramApiException $e) {
            if ($e->reason === TelegramApiException::NETWORK) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * @param 'sendRichMessage'|'editMessageText' $method
     * @param array<string, mixed> $target
     * @throws TelegramApiException
     */
    private function richFirst(string $method, array $target, BotReply $reply, string $command): void
    {
        $plainMethod = $method === 'sendRichMessage' ? 'sendMessage' : $method;
        $plain = $target + TelegramRenderer::plain($reply, $command);

        if (cache()->get(self::NO_RICH) === true) {
            $this->call($plainMethod, $plain);

            return;
        }

        try {
            $this->call($method, $target + ['rich_message' => TelegramRenderer::rich($reply, $command)]);

            return;
        } catch (TelegramApiException $e) {
            if ($e->reason === TelegramApiException::NETWORK) {
                throw $e;
            }
        }

        $this->call($plainMethod, $plain);
        // Plain went through where rich did not: the server, not the chat, refused it.
        // ponytail: one bad block (a dead image URL) also lands here and costs an hour of plain answers.
        cache()->set(self::NO_RICH, true, self::NO_RICH_TTL);
    }

    /**
     * @param array<string, mixed> $params
     * @throws TelegramApiException
     */
    private function call(string $method, array $params): void
    {
        try {
            $this->api->call($method, $params);
        } catch (TelegramApiException $e) {
            if (!str_contains($e->getMessage(), 'message is not modified')) {
                throw $e;
            }
        }
    }
}
