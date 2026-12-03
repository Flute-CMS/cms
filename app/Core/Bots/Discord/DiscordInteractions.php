<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Contracts\DefersReply;
use Flute\Core\Bots\Jobs\DiscordFollowupJob;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Queue\QueueService;
use Flute\Core\Surfaces\Values\Field;
use SodiumException;
use Throwable;

/**
 * What Discord posts to the Interactions Endpoint URL, turned into a call of a
 * site command and its answer. Discord waits three seconds for it.
 */
final class DiscordInteractions
{
    private const PING = 1;
    private const COMMAND = 2;
    private const COMPONENT = 3;
    private const AUTOCOMPLETE = 4;
    private const MODAL_SUBMIT = 5;

    private const REPLY_PONG = 1;
    private const REPLY_MESSAGE = 4;
    private const REPLY_DEFERRED = 5;
    private const REPLY_UPDATE = 7;
    private const REPLY_CHOICES = 8;

    public function __construct(
        private readonly BotCommands $commands,
    ) {
    }

    /** `$signature` and `$publicKey` are hex, as Discord sends and shows them. */
    public static function verify(string $body, string $signature, string $timestamp, string $publicKey): bool
    {
        if (
            $timestamp === ''
            || strlen($signature) !== ( SODIUM_CRYPTO_SIGN_BYTES * 2 )
            || strlen($publicKey) !== ( SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES * 2 )
            || !ctype_xdigit($signature)
            || !ctype_xdigit($publicKey)
        ) {
            return false;
        }

        $rawSignature = hex2bin($signature);
        $rawKey = hex2bin($publicKey);
        if ($rawSignature === false || $rawSignature === '' || $rawKey === false || $rawKey === '') {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($rawSignature, $timestamp . $body, $rawKey);
        } catch (SodiumException) {
            return false;
        }
    }

    /**
     * The caller's Discord id: a member in a server, a plain user in a direct message.
     *
     * @param array<string, mixed> $interaction
     */
    public static function callerId(array $interaction): string
    {
        $id = $interaction['member']['user']['id'] ?? $interaction['user']['id'] ?? '';

        return is_scalar($id) ? (string) $id : '';
    }

    /**
     * @param array<string, mixed> $interaction a verified interaction
     * @param ?User $user the site account linked to the caller
     * @return array<string, mixed> the interaction response
     */
    public function handle(array $interaction, ?User $user): array
    {
        $data = is_array($interaction['data'] ?? null) ? $interaction['data'] : [];

        try {
            return match ((int) ( $interaction['type'] ?? 0 )) {
                self::PING => ['type' => self::REPLY_PONG],
                self::COMMAND => $this->command($interaction, $data, $user),
                self::COMPONENT => $this->pressed($interaction, $data, $user, []),
                self::MODAL_SUBMIT => $this->pressed(
                    $interaction,
                    $data,
                    $user,
                    self::answers($data['components'] ?? []),
                ),
                self::AUTOCOMPLETE => $this->complete($interaction, $data, $user),
                default => self::refusal('bots.errors.failed'),
            };
        } catch (Throwable $e) {
            logs()->error('Discord interaction failed: ' . $e->getMessage(), ['exception' => $e]);

            return self::refusal('bots.errors.failed');
        }
    }

    /**
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function command(array $interaction, array $data, ?User $user): array
    {
        $name = is_string($data['name'] ?? null)
            ? $this->commands->keyOf($data['name'], BotRequest::DISCORD) ?? ''
            : '';
        $command = $this->commands->find($name);
        $args = $command === null ? [] : self::options($command, $data['options'] ?? [])[0];

        $request = self::request($interaction, $user, $name, $args);

        return (
            $this->deferred($interaction, $request) ?? $this->respond(
                $interaction,
                $this->commands->run($request),
                $name,
            )
        );
    }

    /**
     * A button, or a submitted form: both name the command in their `custom_id`.
     *
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $data
     * @param array<string, string> $answers
     * @return array<string, mixed>
     */
    private function pressed(array $interaction, array $data, ?User $user, array $answers): array
    {
        $call = BotCallback::decode(is_string($data['custom_id'] ?? null) ? $data['custom_id'] : '');
        if ($call === null) {
            return self::refusal('bots.errors.expired');
        }

        // What the command itself put on the button wins over anything typed into a form.
        $request = self::request(
            $interaction,
            $user,
            $call['command'],
            array_merge($answers, $call['args']),
            $call['button'],
        );

        if (in_array($call['button'], DiscordForms::BUTTONS, true)) {
            return DiscordForms::press(
                $call['command'],
                (string) $call['button'],
                $call['args'],
                array_values(array_map(strval(...), array_filter((array) ( $data['values'] ?? [] ), is_scalar(...)))),
                self::callerId($interaction),
                fn(string $button, array $args): array => $this->pressed(
                    $interaction,
                    [
                        'custom_id' => BotCallback::encode($call['command'], $button, $args),
                    ],
                    $user,
                    [],
                ),
            );
        }
        $submitted = (int) ( $interaction['type'] ?? 0 ) === self::MODAL_SUBMIT;
        $other = $submitted ? DiscordForms::other($call['command'], $call['button'], $request->args) : null;
        if ($other !== null) {
            return $other;
        }

        $ask = $call['button'] === null ? $this->askOptions($request) : null;
        if ($ask !== null) {
            return $this->respond($interaction, $ask, $call['command']);
        }

        // A form sent in can take long (creating a request, a thread); a button answers at once.
        $deferred = $submitted ? $this->deferred($interaction, $request) : null;

        return $deferred ?? $this->respond($interaction, $this->commands->run($request), $call['command']);
    }

    /**
     * «Thinking…» now and the answer from the queue, for a command that asks for it. Never with a queue that
     * runs inline: the answer would be sent before the acknowledgement exists.
     *
     * @param array<string, mixed> $interaction
     * @return array<string, mixed>|null
     */
    private function deferred(array $interaction, BotRequest $request): ?array
    {
        $command = $this->commands->find($request->name);
        $application = is_scalar($interaction['application_id'] ?? null) ? (string) $interaction['application_id'] : '';
        $token = is_string($interaction['token'] ?? null) ? $interaction['token'] : '';
        if (
            !$command instanceof DefersReply
            || $application === ''
            || $token === ''
            || config('queue.default') === 'sync'
            || ( $private = $command->defers($request) ) === null
        ) {
            return null;
        }
        app(QueueService::class)->push(DiscordFollowupJob::class, [
            'application' => $application,
            'token' => $token,
            'interaction' => is_scalar($interaction['id'] ?? null) ? (string) $interaction['id'] : null,
            'user' => $request->user?->id,
            'caller' => $request->externalId,
            'name' => $request->name,
            'args' => $request->args,
            'button' => $request->button,
            'public' => $request->public,
        ]);

        return ['type' => self::REPLY_DEFERRED, 'data' => ['flags' => $private ? DiscordRenderer::FLAG_EPHEMERAL : 0]];
    }

    /** A button carries no slash options, so a missing required one is asked as a form. */
    private function askOptions(BotRequest $request): ?BotReply
    {
        $command = $this->commands->find($request->name, BotRequest::DISCORD);
        $unset = [];
        $needed = false;
        foreach ($command?->options() ?? [] as $field) {
            if (
                $field instanceof Field
                && $request->arg($field->name) === ''
                && !in_array($field->type, [Field::TOGGLE, Field::DATE], true)
            ) {
                $unset[] = $field;
                $needed = $needed || $field->required;
            }
        }
        if ($command === null || !$needed || $this->commands->refuses($request) !== null) {
            return null;
        }

        return BotReply::ask(__($command->description()), BotCallback::RUN, $unset, $request->args);
    }

    /**
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function complete(array $interaction, array $data, ?User $user): array
    {
        $name = is_string($data['name'] ?? null)
            ? $this->commands->keyOf($data['name'], BotRequest::DISCORD) ?? ''
            : '';
        $command = $this->commands->find($name);
        $choices = [];

        // Suggestions are the command's data: the caller passes the same checks as for running it.
        if ($command instanceof CompletesOptions && BotCommands::allows($command, $user)) {
            [$args, $focused, $typed] = self::options($command, $data['options'] ?? []);
            $found = $focused === null
                ? []
                : $command->complete($focused, $typed, self::request($interaction, $user, $name, $args));

            foreach (array_slice($found, 0, 25, true) as $value => $label) {
                if ((string) $label !== '') {
                    $choices[] = ['name' => mb_substr((string) $label, 0, 100), 'value' => (string) $value];
                }
            }
        }

        return ['type' => self::REPLY_CHOICES, 'data' => ['choices' => $choices]];
    }

    /**
     * @param array<string, mixed> $interaction
     * @return array<string, mixed>
     */
    private function respond(array $interaction, BotReply $reply, string $command): array
    {
        // Discord takes no form in answer to a form.
        if ($reply->form !== [] && (int) ( $interaction['type'] ?? 0 ) !== self::MODAL_SUBMIT) {
            return DiscordForms::open($reply, $command, self::callerId($interaction));
        }

        return [
            'type' => $reply->replace && isset($interaction['message']) ? self::REPLY_UPDATE : self::REPLY_MESSAGE,
            'data' => DiscordRenderer::message($reply, $command),
        ];
    }

    /**
     * @param array<string, mixed> $interaction
     * @param array<string, string> $args
     */
    private static function request(
        array $interaction,
        ?User $user,
        string $name,
        array $args,
        ?string $button = null,
    ): BotRequest {
        return new BotRequest(
            BotRequest::DISCORD,
            $user,
            self::callerId($interaction),
            $name,
            $args,
            $button,
            isset($interaction['guild_id']),
        );
    }

    /**
     * Option values under the command's own field names, and the option being typed.
     *
     * @return array{0: array<string, string>, 1: ?string, 2: string}
     */
    private static function options(BotCommand $command, mixed $options): array
    {
        $names = [];
        foreach ($command->options() as $field) {
            if ($field instanceof Field) {
                $names[DiscordCommandSync::optionName($field)] = $field->name;
            }
        }

        $args = [];
        $focused = null;
        $typed = '';
        foreach (is_array($options) ? $options : [] as $option) {
            $name = is_array($option) && is_string($option['name'] ?? null) ? $names[$option['name']] ?? null : null;
            if ($name === null || !is_scalar($option['value'] ?? null)) {
                continue;
            }
            if (( $option['focused'] ?? false ) === true) {
                $focused = $name;
                $typed = (string) $option['value'];

                continue;
            }
            $args[$name] = (string) $option['value'];
        }

        return [$args, $focused, $typed];
    }

    /**
     * A submitted form's values by field name: inputs sit in a Label, or in an
     * Action Row in forms sent the older way.
     *
     * @return array<string, string>
     */
    private static function answers(mixed $rows): array
    {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $inputs = is_array($row['component'] ?? null) ? [$row['component']] : $row['components'] ?? [];
            foreach (is_array($inputs) ? $inputs : [] as $input) {
                if (!is_array($input) || !is_string($input['custom_id'] ?? null)) {
                    continue;
                }
                // A menu sends a list: several picks of a multi field travel joined, as BotFields reads them.
                $value = is_array($input['values'] ?? null)
                    ? implode(BotFields::SEPARATOR, array_filter($input['values'], is_scalar(...)))
                    : $input['value'] ?? '';
                $out[$input['custom_id']] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $out;
    }

    /** @return array<string, mixed> a line only the caller sees */
    public static function refusal(string $key): array
    {
        return [
            'type' => self::REPLY_MESSAGE,
            'data' => DiscordRenderer::message(BotReply::make('', __($key))->tone(BotReply::TONE_BAD)->private(), ''),
        ];
    }
}
