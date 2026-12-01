<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use Closure;
use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Surfaces\Values\Field;

/**
 * What one modal cannot hold: a field with more options than a menu takes is asked first as a message with
 * pages, and a term not among the presets is typed in a modal of its own. A modal holds no buttons and Discord
 * takes no modal in answer to a modal, so both are messages in between.
 */
final class DiscordForms
{
    public const PAGE = 'form_page';

    public const PICK = 'form_pick';

    public const DONE = 'form_done';

    public const CANCEL = 'form_cancel';

    /** The button that opens the modal of a typed term. */
    public const TERM = 'form_term';

    /** The menu option of a term not among the presets. */
    public const OTHER = 'form_other';

    public const BUTTONS = [self::PAGE, self::PICK, self::DONE, self::CANCEL, self::TERM];

    /** Presses that only redraw the page: they do not spend the caller's budget. */
    public const REDRAWS = [self::PAGE, self::PICK];

    private const REPLY_MESSAGE = 4;
    private const REPLY_UPDATE = 7;
    private const REPLY_MODAL = 9;

    private const KEY = 'bots.discord.form.';

    private const TTL = 600;

    /** Carried by the button of a typed term: the field and the button the form was sent with. */
    private const FIELD = '_f';
    private const SENT = '_b';

    /**
     * The form as a modal, or its first paged field as a message when one does not fit.
     *
     * @return array<string, mixed> interaction response
     */
    public static function open(BotReply $reply, string $command, string $caller): array
    {
        return self::next(
            [
                'command' => $command,
                'button' => $reply->formButton,
                'args' => $reply->formArgs,
                'title' => $reply->title,
                'fields' => array_map(BotFields::flat(...), $reply->form),
                'answers' => [],
            ],
            $caller,
            self::REPLY_MESSAGE,
            null,
        );
    }

    /**
     * A press on a paged field or on the button of a typed term.
     *
     * @param array<string, string> $args the button's own
     * @param list<string> $values what a menu sent
     * @param Closure(string, array<string, string>): array<string, mixed> $run the form's button, its answers
     *     => the response of the command called with them
     * @return array<string, mixed>
     */
    public static function press(
        string $command,
        string $button,
        array $args,
        array $values,
        string $caller,
        Closure $run,
    ): array {
        if ($button === self::TERM) {
            return self::termModal($command, $args);
        }

        $state = cache()->get(self::KEY . $caller);
        $field = is_array($state) && ( $state['command'] ?? null ) === $command
            ? self::field($state, (string) ( $state['at'] ?? '' ))
            : null;
        if (!is_array($state) || $field === null || ( $args['f'] ?? '' ) !== $field->name) {
            return self::said('bots.errors.expired', BotReply::TONE_BAD);
        }
        if ($button === self::CANCEL) {
            cache()->delete(self::KEY . $caller);

            return self::said('bots.form.cancelled', BotReply::TONE_NEUTRAL);
        }

        $options = DiscordRenderer::choices($field);
        $keys = array_column($options, 'value');
        $page = self::page((int) ( $state['page'] ?? 0 ), count($options));
        $picked = array_values(array_intersect($keys, array_map(strval(...), (array) ( $state['picked'] ?? [] ))));
        $sent = array_values(array_intersect($keys, $values));

        if ($button === self::PAGE) {
            $state['page'] = self::page((int) ( $args['p'] ?? 0 ), count($options));
        } elseif ($button === self::PICK && $field->type === Field::MULTI) {
            $shown = array_slice($keys, $page * DiscordRenderer::MENU, DiscordRenderer::MENU);
            $state['picked'] = self::pick($picked, $shown, $sent);
        } elseif ($button === self::PICK && $sent === []) {
            return self::step($state, $field, self::REPLY_UPDATE);
        } else {
            $state['answers'][$field->name] = $button === self::DONE
                ? implode(BotFields::SEPARATOR, $picked)
                : $sent[0] ?? '';

            return self::next($state, $caller, self::REPLY_UPDATE, $run);
        }

        cache()->set(self::KEY . $caller, $state, self::TTL);

        return self::step($state, $field, self::REPLY_UPDATE);
    }

    /**
     * A form sent with {@see OTHER} picked: a button that opens the modal of that term.
     *
     * @param array<string, string> $args everything the form sent, the term too
     * @return ?array<string, mixed> null when no term was left to type
     */
    public static function other(string $command, ?string $button, array $args): ?array
    {
        $name = array_search(self::OTHER, $args, true);
        if (!is_string($name)) {
            return null;
        }
        unset($args[$name]);
        $args += [self::FIELD => $name, self::SENT => $button ?? BotCallback::RUN];

        return [
            'type' => self::REPLY_MESSAGE,
            'data' => DiscordRenderer::message(
                BotReply::make(__('bots.form.other_term'), __('bots.discord.term_press'))
                    ->private()
                    ->buttons(BotButton::press(__('bots.form.other_term'), self::TERM, $args, BotButton::PRIMARY)),
                $command,
            ),
        ];
    }

    /**
     * Picks of a multi field after its menu on one page sent `$sent`: what is ticked on other pages stays.
     *
     * @param list<string> $picked
     * @param list<string> $shown the options of that page
     * @param list<string> $sent
     * @return list<string>
     */
    public static function pick(array $picked, array $shown, array $sent): array
    {
        return array_values(array_unique([...array_diff($picked, $shown), ...array_intersect($shown, $sent)]));
    }

    public static function page(int $page, int $options): int
    {
        return min(max(0, (int) ceil($options / DiscordRenderer::MENU) - 1), max(0, $page));
    }

    /**
     * @param array<string, mixed> $state
     * @param ?Closure(string, array<string, string>): array<string, mixed> $run
     * @return array<string, mixed>
     */
    private static function next(array $state, string $caller, int $type, ?Closure $run): array
    {
        $args = $state['args'] + $state['answers'];
        $rest = [];
        foreach ($state['fields'] as $flat) {
            $field = BotFields::field($flat);
            if ($field !== null && !array_key_exists($field->name, $state['answers'])) {
                $rest[] = $field;
            }
        }
        foreach ($rest as $field) {
            $options = DiscordRenderer::choices($field);
            if (count($options) > DiscordRenderer::MENU && $field->asked($args)) {
                $state['at'] = $field->name;
                $state['page'] = 0;
                $state['picked'] = array_column(
                    array_filter($options, static fn(array $o): bool => $o['default']),
                    'value',
                );
                cache()->set(self::KEY . $caller, $state, self::TTL);

                return self::step($state, $field, $type);
            }
        }
        if (isset($state['at'])) {
            cache()->delete(self::KEY . $caller);
        }

        return (
            $rest === [] && $run !== null
                ? $run($state['button'], $args)
                : [
                    'type' => self::REPLY_MODAL,
                    'data' => DiscordRenderer::modal(
                        BotReply::ask($state['title'], $state['button'], $rest, $args),
                        $state['command'],
                    ),
                ]
        );
    }

    /**
     * @param array<string, string> $args
     * @return array<string, mixed>
     */
    private static function termModal(string $command, array $args): array
    {
        $name = $args[self::FIELD] ?? '';
        $sent = $args[self::SENT] ?? '';
        unset($args[self::FIELD], $args[self::SENT]);
        try {
            $field = new Field($name, 'bots.form.other_term', Field::DURATION, true);
        } catch (\InvalidArgumentException) {
            return self::said('bots.errors.expired', BotReply::TONE_BAD);
        }

        return [
            'type' => self::REPLY_MODAL,
            'data' => DiscordRenderer::modal(
                BotReply::ask(__('bots.form.other_term'), $sent, [$field], $args),
                $command,
            ),
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private static function step(array $state, Field $field, int $type): array
    {
        $options = DiscordRenderer::choices($field);

        return [
            'type' => $type,
            'data' => DiscordRenderer::step(
                (string) $state['title'],
                $field,
                $options,
                self::page((int) ( $state['page'] ?? 0 ), count($options)),
                array_values(array_map(strval(...), (array) ( $state['picked'] ?? [] ))),
                (string) $state['command'],
            ),
        ];
    }

    /** @param array<string, mixed> $state */
    private static function field(array $state, string $name): ?Field
    {
        foreach (is_array($state['fields'] ?? null) ? $state['fields'] : [] as $flat) {
            $field = BotFields::field($flat);
            if ($field?->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function said(string $key, string $tone): array
    {
        return [
            'type' => self::REPLY_UPDATE,
            'data' => DiscordRenderer::message(BotReply::make('', __($key))->tone($tone)->private(), ''),
        ];
    }
}
