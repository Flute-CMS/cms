<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\TelegramChat;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Surfaces\Values\Field;
use Throwable;

/** Telegram has no slash-command options: missing required ones are asked as a form, {@see CompletesOptions} fields by picking. */
final class TelegramOptions
{
    public function __construct(
        private readonly BotCommands $commands,
    ) {
    }

    /**
     * @param array<string, string> $args what the call already carries
     * @return BotReply|array{form: BotReply, complete: list<string>, typed: ?string}|null null = nothing to ask,
     *     a reply = the caller may not run it
     */
    public function ask(TelegramContext $ctx, string $name, array $args): BotReply|array|null
    {
        $command = $this->commands->find($name, BotRequest::TELEGRAM);

        try {
            $options = array_values(array_filter(
                $command?->options() ?? [],
                static fn(mixed $field): bool => $field instanceof Field,
            ));
        } catch (Throwable $e) {
            logs()->warning('Bot command options failed: ' . $e->getMessage(), ['command' => $name]);

            return null;
        }
        $missing = array_filter(
            $options,
            static fn(Field $field): bool => $field->required && ( $args[$field->name] ?? '' ) === '',
        );
        if ($command === null || $missing === []) {
            return null;
        }

        $refused = $this->commands->refuses(self::request($ctx, $name, $args));
        if ($refused !== null) {
            return $refused;
        }

        $complete = [];
        foreach ($command instanceof CompletesOptions ? $options : [] as $field) {
            if ($field->type === Field::TEXT) {
                $complete[] = $field->name;
            }
        }
        $first = $options[0]->name;
        $typed = in_array($first, $complete, true) && isset($args[$first]) ? $args[$first] : null;
        if ($typed !== null) {
            unset($args[$first]);
        }

        return [
            'form' => BotReply::ask(
                __($command->description()),
                BotCallback::RUN,
                array_values(array_filter($options, static fn(Field $field): bool => !isset($args[$field->name]))),
                $args,
            ),
            'complete' => $complete,
            'typed' => $typed,
        ];
    }

    /** @return array<int|string, string> value => label; nothing for a caller who may not run the command */
    public function suggest(TelegramContext $ctx, string $name, string $field, string $typed): array
    {
        $command = $this->commands->find($name, BotRequest::TELEGRAM);
        $request = self::request($ctx, $name, []);
        if (!$command instanceof CompletesOptions || $this->commands->refuses($request) !== null) {
            return [];
        }

        try {
            return $command->complete($field, $typed, $request);
        } catch (Throwable $e) {
            logs()->warning('Bot command completion failed: ' . $e->getMessage(), ['command' => $name]);

            return [];
        }
    }

    public static function userOf(string $telegramId): ?User
    {
        $chat = TelegramChat::findOne(['chat_id' => $telegramId]);

        // Signed in through Telegram but never pressed Start through the site: the login is the link.
        return $chat !== null ? User::findByPK($chat->user_id) : TelegramNotifier::loginOwner($telegramId);
    }

    /** @param array<string, string> $args */
    private static function request(TelegramContext $ctx, string $name, array $args): BotRequest
    {
        return new BotRequest(
            BotRequest::TELEGRAM,
            self::userOf($ctx->userId),
            $ctx->userId,
            $name,
            $args,
            null,
            $ctx->public,
        );
    }
}
