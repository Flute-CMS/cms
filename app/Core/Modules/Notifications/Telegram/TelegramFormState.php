<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\BotFields;
use Flute\Core\Surfaces\Values\Field;

/** Plain arrays in the cache, so nothing has to unserialize an object. */
final class TelegramFormState
{
    private const KEY = 'telegram.form.';

    /** @return ?array<string, mixed> */
    public static function load(TelegramContext $ctx): ?array
    {
        $state = cache()->get(self::key($ctx));

        return is_array($state)
        && is_array($state['fields'] ?? null)
        && is_array($state['answers'] ?? null)
        && is_array($state['args'] ?? null)
        && is_int($state['at'] ?? null)
        && is_string($state['command'] ?? null)
        && is_string($state['button'] ?? null)
        && is_string($state['title'] ?? null)
            ? $state
            : null;
    }

    /** @param array<string, mixed> $state */
    public static function current(array $state): ?Field
    {
        return BotFields::field($state['fields'][$state['at']] ?? null);
    }

    /**
     * @param array<string, mixed> $state
     * @return list<string>
     */
    public static function completed(array $state): array
    {
        return (
            is_array($state['complete'] ?? null) ? array_values(array_filter($state['complete'], is_string(...))) : []
        );
    }

    /**
     * @param array<string, mixed> $state
     * @return array<array-key, string>
     */
    public static function matches(array $state): array
    {
        return is_array($state['matches'] ?? null) ? array_map('strval', $state['matches']) : [];
    }

    /**
     * @return ?array<array-key, string> value => label when the field is answered with a button; a term's
     *     presets are keyed as the term text {@see BotFields} reads
     */
    public static function choices(Field $field): ?array
    {
        $labels = array_map(static fn(mixed $label): string => (string) __((string) $label), $field->options);

        return match (true) {
            in_array($field->type, [Field::SELECT, Field::SEGMENT, Field::MULTI], true) => $labels,
            $field->type === Field::TOGGLE => ['1' => (string) __('bots.form.yes'), '0' => (string) __('bots.form.no')],
            $field->type === Field::DURATION && $labels !== [] => array_combine(array_map(
                static fn(int|string $s): string => BotFields::answer($field, (int) $s),
                array_keys($labels),
            ), $labels),
            default => null,
        };
    }

    /**
     * The keys ticked so far in a multi field: the field's own default until the first press.
     *
     * @param array<string, mixed> $state
     * @return list<string>
     */
    public static function picked(array $state, Field $field): array
    {
        $picked = is_array($state['picked'] ?? null) ? $state['picked'] : (array) $field->value;
        $keys = array_map(strval(...), array_keys($field->options));

        return array_values(array_intersect($keys, array_map(strval(...), array_filter($picked, is_scalar(...)))));
    }

    public static function key(TelegramContext $ctx): string
    {
        return self::KEY . $ctx->chatId . '.' . $ctx->userId;
    }
}
