<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Closure;
use Flute\Core\Bots\BotCallback;
use Flute\Core\Surfaces\Values\Field;

/** The inline keyboard of a field answered with buttons: a page of options, paging, and a multi field's ticks. */
final class TelegramChoices
{
    public const PAGE = 10;

    private const TICKED = "\u{2705} ";

    /**
     * The question's whole keyboard: its buttons, then Skip (an optional field) and Cancel.
     *
     * @param array<string, mixed> $state
     * @param array<array-key, string> $choices
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}
     */
    public static function markup(array $state, Field $field, array $choices): array
    {
        $data = self::data($state, $field);
        $service = [self::button(__('bots.form.cancel'), $data(TelegramForms::CANCEL))];
        if (!$field->required) {
            array_unshift($service, self::button(__('bots.form.skip'), $data(TelegramForms::SKIP)));
        }

        return ['inline_keyboard' => [...self::rows($field, $choices, $state, $data), $service]];
    }

    /**
     * @param array<array-key, string> $choices value => label
     * @param array<string, mixed> $state the form, for the page and what a multi field has ticked
     * @param Closure(string, array<string, string>=): string $data button name, arguments => callback data
     * @return list<list<array{text: string, callback_data: string}>>
     */
    public static function rows(Field $field, array $choices, array $state, Closure $data): array
    {
        $multi = $field->type === Field::MULTI;
        $picked = $multi ? TelegramFormState::picked($state, $field) : [];
        $pages = max(1, (int) ceil(count($choices) / self::PAGE));
        $page = min($pages - 1, max(0, (int) ( $state['page'] ?? 0 )));

        $buttons = [];
        $keys = array_keys($choices);
        foreach (array_slice($keys, $page * self::PAGE, self::PAGE) as $offset => $key) {
            $label = $choices[$key];
            $ticked = $multi && in_array((string) $key, $picked, true);
            $buttons[] = self::button(( $ticked ? self::TICKED : '' ) . $label, $data(
                $multi ? TelegramForms::TICK : TelegramForms::PICK,
                ['i' => (string) ( ( $page * self::PAGE ) + $offset )],
            ));
        }
        $short = $choices !== [] && max(array_map(mb_strlen(...), $choices)) <= 12;
        $rows = array_chunk($buttons, $multi ? ( $short ? 2 : 1 ) : ( $short ? 3 : 2 ));

        if ($pages > 1) {
            $nav = [];
            if ($page > 0) {
                $nav[] = self::button(
                    __('bots.form.prev'),
                    $data(TelegramForms::PAGE, ['p' => (string) ( $page - 1 )]),
                );
            }
            if ($page < ( $pages - 1 )) {
                $nav[] = self::button(
                    __('bots.form.next', [':page' => $page + 2, ':pages' => $pages]),
                    $data(TelegramForms::PAGE, ['p' => (string) ( $page + 1 )]),
                );
            }
            $rows[] = $nav;
        }

        if ($multi) {
            $groups = [];
            foreach (array_keys($field->groups) as $index => $heading) {
                $groups[] = self::button(
                    __('bots.form.all_of', [':group' => __((string) $heading)]),
                    $data(TelegramForms::GROUP, ['g' => (string) $index]),
                );
            }
            array_push($rows, ...array_chunk($groups, 2));
            $rows[] = [self::button(__('bots.form.done', [':count' => count($picked)]), $data(TelegramForms::DONE))];
        }
        if ($field->type === Field::DURATION && $choices !== []) {
            $rows[] = [self::button(__('bots.form.other_term'), $data(TelegramForms::OTHER))];
        }

        return $rows;
    }

    /**
     * The form after a press of a page, an option or a group of a multi field: a group whose options are all
     * ticked is cleared, otherwise all of them are ticked.
     *
     * @param array<array-key, string> $choices
     * @param array<string, mixed> $state
     * @param array<string, string> $args
     * @return array<string, mixed>
     */
    public static function press(Field $field, array $choices, array $state, string $button, array $args): array
    {
        if ($button === TelegramForms::PAGE) {
            return ['page' => (int) ( $args['p'] ?? 0 )] + $state;
        }
        $index = (int) ( $args[$button === TelegramForms::GROUP ? 'g' : 'i'] ?? -1 );
        $picked = TelegramFormState::picked($state, $field);
        $keys = array_map(strval(...), array_keys($choices));
        $heading = array_keys($field->groups)[$index] ?? null;
        $target = $button === TelegramForms::GROUP
            ? ( $heading === null ? [] : array_map(strval(...), $field->groups[$heading]) )
            : array_filter([$keys[$index] ?? null], is_string(...));
        $target = array_values(array_intersect($keys, $target));

        $next = array_diff($target, $picked) === [] ? array_diff($picked, $target) : [...$picked, ...$target];
        $state['picked'] = array_values(array_intersect($keys, $next));

        return $state;
    }

    /**
     * Callback data of the question's buttons: they name the field, so a press on an older question is ignored.
     *
     * @param array<string, mixed> $state
     * @return Closure(string, array<string, string>=): string
     */
    public static function data(array $state, Field $field): Closure
    {
        return static fn(string $button, array $args = []): string => BotCallback::encode(
            (string) $state['command'],
            $button,
            ['f' => $field->name] + $args,
        );
    }

    /** @return array{text: string, callback_data: string} */
    public static function button(string $text, string $data): array
    {
        return ['text' => mb_substr($text, 0, 64), 'callback_data' => $data];
    }
}
