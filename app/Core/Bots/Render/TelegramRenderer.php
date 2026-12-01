<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Render;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;

/**
 * A BotReply as Telegram draws it: a rich message of blocks, or plain HTML with an inline keyboard.
 */
final class TelegramRenderer
{
    /** @return array<string, mixed> the `rich_message` of sendRichMessage */
    public static function rich(BotReply $reply, string $command): array
    {
        $blocks = [];

        if ($reply->title !== '') {
            $blocks[] = ['type' => 'heading', 'size' => 3, 'text' => $reply->title];
        }
        if ($reply->image !== null) {
            $blocks[] = ['type' => 'photo', 'photo' => ['type' => 'photo', 'media' => $reply->image]];
        }
        foreach ($reply->text as $text) {
            $blocks[] = ['type' => 'paragraph', 'text' => $text];
        }

        $rows = [];
        foreach ($reply->facts as $fact) {
            if ($fact['heading']) {
                $blocks = self::table($blocks, $rows);
                $rows = [];
                $blocks[] = ['type' => 'heading', 'size' => 4, 'text' => $fact['label']];

                continue;
            }
            $value = $fact['at'] === null
                ? $fact['value']
                : [
                    'type' => 'date_time',
                    'text' => $fact['value'],
                    'unix_time' => $fact['at']->getTimestamp(),
                    'date_time_format' => 'dt',
                ];
            $rows[] = [self::cell(['type' => 'bold', 'text' => $fact['label']]), self::cell($value)];
        }
        $blocks = self::table($blocks, $rows);

        foreach ($reply->buttons as $row) {
            $blocks[] = [
                'type' => 'buttons',
                'buttons' => array_map(
                    static fn(BotButton $button): array => self::button($button, $command),
                    array_slice($row, 0, 8),
                ),
            ];
        }

        if ($reply->footer !== '') {
            $blocks[] = ['type' => 'footer', 'text' => $reply->footer];
        }

        return ['blocks' => $blocks === [] ? [['type' => 'paragraph', 'text' => '…']] : $blocks];
    }

    /** @return array{text: string, parse_mode: string, reply_markup?: array<string, mixed>} sendMessage parameters */
    public static function plain(BotReply $reply, string $command): array
    {
        $parts = [];
        if ($reply->title !== '') {
            $parts[] = '<b>' . self::e($reply->title) . '</b>';
        }
        foreach ($reply->text as $text) {
            $parts[] = self::e($text);
        }
        if ($reply->facts !== []) {
            $parts[] = implode("\n", array_map(static fn(array $fact): string => $fact['heading']
                ? "\n<b>" . self::e($fact['label']) . '</b>'
                : '<b>' . self::e($fact['label']) . ':</b> ' . self::e($fact['value']), $reply->facts));
        }
        if ($reply->footer !== '') {
            $parts[] = '<i>' . self::e($reply->footer) . '</i>';
        }

        $out = ['text' => mb_substr(implode("\n\n", $parts) ?: '…', 0, 4096), 'parse_mode' => 'HTML'];

        $keyboard = [];
        foreach ($reply->buttons as $row) {
            $keyboard[] = array_map(
                static fn(BotButton $button): array => self::button($button, $command),
                array_slice($row, 0, 8),
            );
        }
        if ($keyboard !== []) {
            $out['reply_markup'] = ['inline_keyboard' => $keyboard];
        }

        return $out;
    }

    /** @return array<string, mixed> the same shape serves InlineKeyboardButton and RichMessageButton */
    private static function button(BotButton $button, string $command): array
    {
        $out = ['text' => mb_substr($button->label, 0, 64)];
        if ($button->style !== BotButton::PLAIN) {
            $out['style'] = $button->style;
        }

        return $button->url !== null
            ? $out + ['url' => $button->url]
            : $out
            + ['callback_data' => BotCallback::encode(
                $button->command ?? $command,
                (string) $button->name,
                $button->args,
            )];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<list<array<string, mixed>>> $rows
     * @return list<array<string, mixed>>
     */
    private static function table(array $blocks, array $rows): array
    {
        if ($rows !== []) {
            $blocks[] = ['type' => 'table', 'cells' => $rows, 'is_compact' => true, 'is_striped' => true];
        }

        return $blocks;
    }

    /** @return array<string, mixed> */
    private static function cell(mixed $text): array
    {
        return ['text' => $text, 'align' => 'left', 'valign' => 'middle'];
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
