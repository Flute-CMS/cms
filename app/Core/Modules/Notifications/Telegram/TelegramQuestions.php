<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Surfaces\Values\Field;

/** The messages of a form: a question with its keyboard, the matches of typed text, and a question closed with its answer. */
final class TelegramQuestions
{
    public function __construct(
        private readonly TelegramBotApi $api,
    ) {
    }

    /** @param array<string, mixed> $state */
    public function offer(TelegramContext $ctx, array $state, Field $field, string $typed): void
    {
        $data = TelegramChoices::data($state, $field);
        $rows = [];
        foreach (array_values(TelegramFormState::matches($state)) as $index => $label) {
            $rows[] = [TelegramChoices::button($label, $data(TelegramForms::PICK, ['i' => (string) $index]))];
        }
        $rows[] = [
            TelegramChoices::button(__('bots.form.again'), $data(TelegramForms::AGAIN)),
            TelegramChoices::button(__('bots.form.cancel'), $data(TelegramForms::CANCEL)),
        ];

        $this->api->call('sendMessage', [
            'chat_id' => $ctx->chatId,
            'text' => self::e(__('bots.form.choose', [
                ':field' => mb_strtolower(__($field->label)),
                ':typed' => mb_substr($typed, 0, 64),
            ])),
            'parse_mode' => 'HTML',
            'reply_markup' => ['inline_keyboard' => $rows],
        ]);
    }

    /** @param array<string, mixed> $state */
    public function ask(TelegramContext $ctx, array $state, Field $field, string $error = ''): void
    {
        $lines = [];
        if ($error !== '') {
            $lines[] = self::e($error);
        }
        if ($state['title'] !== '') {
            $lines[] = '<b>' . self::e($state['title']) . '</b>';
        }
        $lines[] = self::e(__($field->label));
        if ($field->description !== '') {
            $lines[] = '<i>' . self::e(__($field->description)) . '</i>';
        }

        $choices = $state['typing'] ?? false ? null : TelegramFormState::choices($field);
        if ($field->type === Field::DURATION && $choices === null) {
            $lines[] = '<i>' . self::e(__('bots.form.term_hint')) . '</i>';
        }
        if ($choices !== null) {
            $markup = TelegramChoices::markup($state, $field, $choices);
        } elseif (!$field->required) {
            // One message carries either buttons or a forced reply; "Skip" needs the buttons.
            $lines[] = '<i>' . self::e(__('bots.form.type')) . '</i>';
            $markup = TelegramChoices::markup($state, $field, []);
        } else {
            $lines[] = '<i>' . self::e(__('bots.telegram.cancel_hint')) . '</i>';
            $markup = ['force_reply' => true, 'input_field_placeholder' => mb_substr(__($field->label), 0, 64)];
        }

        $this->api->call('sendMessage', [
            'chat_id' => $ctx->chatId,
            'text' => implode("\n\n", $lines),
            'parse_mode' => 'HTML',
            'reply_markup' => $markup,
        ]);
    }

    /**
     * @param array<string, mixed> $state
     * @param array<array-key, string> $choices
     */
    public function redraw(TelegramContext $ctx, array $state, Field $field, array $choices): void
    {
        if ($ctx->messageId === null) {
            return;
        }

        try {
            $this->api->call('editMessageReplyMarkup', [
                'chat_id' => $ctx->chatId,
                'message_id' => $ctx->messageId,
                'reply_markup' => TelegramChoices::markup($state, $field, $choices),
            ]);
        } catch (TelegramApiException $e) {
            logs()->debug('Telegram form keyboard was not redrawn: ' . $e->reason);
        }
    }

    /** Replaces the pressed question with its outcome, so its buttons cannot be pressed twice. */
    public function close(TelegramContext $ctx, string $html): void
    {
        if ($ctx->messageId === null) {
            return;
        }

        try {
            $this->api->call('editMessageText', [
                'chat_id' => $ctx->chatId,
                'message_id' => $ctx->messageId,
                'text' => $html,
                'parse_mode' => 'HTML',
            ]);
        } catch (TelegramApiException $e) {
            logs()->debug('Telegram form question was not redrawn: ' . $e->reason);
        }
    }

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
