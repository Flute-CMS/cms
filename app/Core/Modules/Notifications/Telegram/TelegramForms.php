<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Closure;
use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Surfaces\Values\Field;

/**
 * A command's form, asked one field at a time in the caller's private chat: buttons for a choice, a reply for text.
 */
final class TelegramForms
{
    public const PICK = 'form_pick';

    public const SKIP = 'form_skip';

    public const CANCEL = 'form_cancel';

    public const AGAIN = 'form_again';

    /** A multi field: tick an option, tick a group, send what is ticked. */
    public const TICK = 'form_tick';

    public const GROUP = 'form_group';

    public const DONE = 'form_done';

    public const PAGE = 'form_page';

    /** A term not among the presets: typed instead. */
    public const OTHER = 'form_other';

    /** Presses that only redraw the question's keyboard. */
    public const REDRAWS = [self::TICK, self::GROUP, self::PAGE];

    public const BUTTONS = [
        self::PICK,
        self::SKIP,
        self::CANCEL,
        self::AGAIN,
        self::TICK,
        self::GROUP,
        self::DONE,
        self::PAGE,
        self::OTHER,
    ];

    private const MATCHES = 8;

    private const TTL = 600;

    /**
     * @param ?Closure(TelegramContext, string, string, string): array<int|string, string> $complete
     *     command, field, typed text => value => label of what matches
     */
    private readonly TelegramQuestions $questions;

    public function __construct(
        TelegramBotApi $api,
        private readonly ?Closure $complete = null,
    ) {
        $this->questions = new TelegramQuestions($api);
    }

    public function waiting(TelegramContext $ctx): bool
    {
        return TelegramFormState::load($ctx) !== null;
    }

    public function forget(TelegramContext $ctx): void
    {
        cache()->delete(TelegramFormState::key($ctx));
    }

    /**
     * @param list<string> $complete fields answered by picking from what the typed text matches
     * @param ?string $typed the answer to the first field, given with the command
     * @return ?array{command: string, button: string, args: array<string, string>} the call to make once
     *     nothing is left to ask; null while a question is out
     * @throws TelegramApiException when the question could not be delivered
     */
    public function open(
        TelegramContext $ctx,
        string $command,
        BotReply $reply,
        array $complete = [],
        ?string $typed = null,
    ): ?array {
        $state = [
            'command' => $command,
            'button' => $reply->formButton,
            'args' => $reply->formArgs,
            'title' => $reply->title,
            'fields' => array_map(BotFields::flat(...), $reply->form),
            'answers' => [],
            'at' => 0,
            'complete' => $complete,
            'matches' => [],
        ];
        $first = TelegramFormState::current($state);

        return $typed !== null && $first !== null
            ? $this->respond($ctx, $state, $first, $typed)
            : $this->advance($ctx, $state);
    }

    /**
     * @return ?array{command: string, button: string, args: array<string, string>}
     * @throws TelegramApiException
     */
    public function answer(TelegramContext $ctx, string $text): ?array
    {
        $state = TelegramFormState::load($ctx);
        $field = $state !== null ? TelegramFormState::current($state) : null;
        if ($state === null || $field === null) {
            return null;
        }

        if (TelegramFormState::choices($field) !== null && !( $state['typing'] ?? false )) {
            $this->questions->ask($ctx, $state, $field);

            return null;
        }

        return $this->respond($ctx, $state, $field, $text);
    }

    /**
     * @param array<string, string> $args
     * @return ?array{command: string, button: string, args: array<string, string>}
     * @throws TelegramApiException
     */
    public function press(TelegramContext $ctx, string $button, array $args): ?array
    {
        $state = TelegramFormState::load($ctx);
        $field = $state !== null ? TelegramFormState::current($state) : null;
        if ($state === null || $field === null) {
            $this->questions->close($ctx, TelegramQuestions::e(__('bots.errors.expired')));

            return null;
        }

        if ($button === self::CANCEL) {
            $this->forget($ctx);
            $this->questions->close($ctx, TelegramQuestions::e(__('bots.form.cancelled')));

            return null;
        }

        // A button of a question that was already answered.
        if (( $args['f'] ?? '' ) !== $field->name) {
            return null;
        }

        if ($button === self::AGAIN) {
            $this->questions->close($ctx, TelegramQuestions::e(__('bots.form.again')));
            $this->questions->ask($ctx, $state, $field);

            return null;
        }

        $label = '<b>' . TelegramQuestions::e(__($field->label)) . ':</b> ';
        if ($button === self::SKIP) {
            if ($field->required) {
                return null;
            }
            $this->questions->close($ctx, $label . '—');
            $state['at']++;

            return $this->advance($ctx, $state);
        }

        $choices = TelegramFormState::choices($field) ?? TelegramFormState::matches($state);
        if (in_array($button, self::REDRAWS, true)) {
            $state = TelegramChoices::press($field, $choices, $state, $button, $args);
            cache()->set(TelegramFormState::key($ctx), $state, self::TTL);
            $this->questions->redraw($ctx, $state, $field, $choices);

            return null;
        }
        if ($button === self::OTHER) {
            $state['typing'] = true;
            cache()->set(TelegramFormState::key($ctx), $state, self::TTL);
            $this->questions->close($ctx, $label . TelegramQuestions::e(__('bots.form.other_term')));
            $this->questions->ask($ctx, $state, $field);

            return null;
        }
        if ($button === self::DONE) {
            $picked = TelegramFormState::picked($state, $field);
            $labels = array_map(static fn(string $key): string => $choices[$key] ?? $key, $picked);
            $this->questions->close($ctx, $label . TelegramQuestions::e($labels === [] ? '—' : implode(', ', $labels)));

            return $this->accept($ctx, $state, $field, implode(BotFields::SEPARATOR, $picked));
        }

        $value = array_keys($choices)[(int) ( $args['i'] ?? -1 )] ?? null;
        if ($value === null) {
            return null;
        }
        $this->questions->close($ctx, $label . TelegramQuestions::e($choices[$value]));

        return $this->accept($ctx, $state, $field, (string) $value);
    }

    /**
     * @param array<string, mixed> $state
     * @return ?array{command: string, button: string, args: array<string, string>}
     */
    private function respond(TelegramContext $ctx, array $state, Field $field, string $text): ?array
    {
        if ($this->complete === null || !in_array($field->name, TelegramFormState::completed($state), true)) {
            return $this->accept($ctx, $state, $field, $text);
        }

        $found = [];
        foreach (( $this->complete )($ctx, (string) $state['command'], $field->name, $text) as $value => $label) {
            if ((string) $label !== '' && count($found) < self::MATCHES) {
                $found[(string) $value] = (string) $label;
            }
        }
        // A field with nothing to suggest at all (a comment) takes the text as typed.
        if ($found === [] && ( $this->complete )($ctx, (string) $state['command'], $field->name, '') === []) {
            return $this->accept($ctx, $state, $field, $text);
        }
        if ($found === []) {
            cache()->set(TelegramFormState::key($ctx), $state, self::TTL);
            $this->questions->ask($ctx, $state, $field, __('bots.form.none', [':typed' => mb_substr($text, 0, 64)]));

            return null;
        }

        $state['matches'] = $found;
        cache()->set(TelegramFormState::key($ctx), $state, self::TTL);
        $this->questions->offer($ctx, $state, $field, $text);

        return null;
    }

    /**
     * @param array<string, mixed> $state
     * @return ?array{command: string, button: string, args: array<string, string>}
     */
    private function accept(TelegramContext $ctx, array $state, Field $field, string $raw): ?array
    {
        [$values, $errors] = BotFields::check([$field], [$field->name => $raw] + $state['answers']);
        if ($errors !== []) {
            $this->questions->ask($ctx, $state, $field, (string) reset($errors));

            return null;
        }

        $value = $values[$field->name] ?? null;
        if ($value !== null && $value !== []) {
            $state['answers'][$field->name] = BotFields::answer($field, $value);
        }
        $state['at']++;
        $state['matches'] = [];

        return $this->advance($ctx, $state);
    }

    /**
     * @param array<string, mixed> $state
     * @return ?array{command: string, button: string, args: array<string, string>}
     */
    private function advance(TelegramContext $ctx, array $state): ?array
    {
        unset($state['picked'], $state['page'], $state['typing']);
        for (; $state['at'] < count($state['fields']); $state['at']++) {
            $field = TelegramFormState::current($state);
            if ($field === null || !$field->asked($state['answers'])) {
                continue;
            }

            cache()->set(TelegramFormState::key($ctx), $state, self::TTL);

            try {
                $this->questions->ask($ctx, $state, $field);
            } catch (TelegramApiException $e) {
                $this->forget($ctx);

                throw $e;
            }

            return null;
        }

        $this->forget($ctx);

        return [
            'command' => $state['command'],
            'button' => $state['button'],
            'args' => $state['args'] + $state['answers'],
        ];
    }
}
