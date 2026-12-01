<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/**
 * Tells Discord which slash commands the site's bot has. Every command is
 * listed, permission-gated ones too: Discord only lets a user call what was
 * registered, and the caller is checked when the command runs.
 */
final class DiscordCommandSync
{
    private const STRING = 3;
    private const INTEGER = 4;

    public function __construct(
        private readonly BotCommands $commands,
    ) {
    }

    /** A field's name as Discord takes it; an interaction's option is matched back by the same rule. */
    public static function optionName(Field $field): string
    {
        return substr(strtolower($field->name), 0, 32);
    }

    /**
     * @param bool $global where the commands may be called is said only for site-wide commands:
     *     a server's own commands live in that server alone
     * @return list<array<string, mixed>>
     */
    public function payload(bool $global = true): array
    {
        $out = [];
        foreach ($this->commands->listed(BotRequest::DISCORD) as $listed) {
            $completes = $this->commands->find($listed['key']) instanceof CompletesOptions;
            $options = array_values(array_filter(array_map(static fn(Field $field): ?array => self::option(
                $field,
                $completes,
            ), $listed['options'])));
            // Discord refuses a required option that follows an optional one.
            usort($options, static fn(array $a, array $b): int => $b['required'] <=> $a['required']);

            $out[] =
                [
                    'name' => $listed['name'],
                    'description' => $listed['description'] !== '' ? $listed['description'] : $listed['name'],
                    'type' => 1,
                    'options' => array_slice($options, 0, 25),
                ] + ( $global ? ['contexts' => [0, 1, 2], 'integration_types' => [0]] : [] );
        }

        return $out;
    }

    /**
     * Where a command list lives: one server's when `$guildId` is given, the site-wide one otherwise.
     *
     * @throws DiscordApiException
     */
    public static function path(string $applicationId, string $guildId = ''): string
    {
        if (!ctype_digit($applicationId) || $guildId !== '' && !ctype_digit($guildId)) {
            throw new DiscordApiException(DiscordApiException::API, 'The application or server id is not a number.');
        }

        return '/applications/' . $applicationId . ( $guildId !== '' ? '/guilds/' . $guildId : '' ) . '/commands';
    }

    /**
     * Replaces the whole command list; a server's own list shows there at once.
     *
     * @return int how many commands Discord now has
     * @throws DiscordApiException
     */
    public function sync(DiscordApi $api, string $applicationId, string $guildId = ''): int
    {
        $payload = $this->payload($guildId === '');
        $api->call('PUT', self::path($applicationId, $guildId), $payload);

        return count($payload);
    }

    /** @return ?array<string, mixed> null = a field a slash command cannot ask */
    private static function option(Field $field, bool $completes): ?array
    {
        $type = match ($field->type) {
            Field::TEXT, Field::TEXTAREA, Field::SELECT, Field::SEGMENT => self::STRING,
            Field::NUMBER => self::INTEGER,
            default => null,
        };
        if ($type === null) {
            return null;
        }

        $name = self::optionName($field);
        $description = mb_substr(__($field->description !== '' ? $field->description : $field->label), 0, 100);
        $option = [
            'type' => $type,
            'name' => $name,
            'description' => $description !== '' ? $description : $name,
            'required' => $field->required,
        ];

        $choices = [];
        foreach (array_slice($field->options, 0, 25, true) as $value => $label) {
            $choices[] = ['name' => mb_substr(__($label), 0, 100), 'value' => (string) $value];
        }

        return match (true) {
            $choices !== [] && $type === self::STRING => $option + ['choices' => $choices],
            $type === self::STRING => $option + ( $completes ? ['autocomplete' => true] : [] ),
            default => $option + ( $field->max !== null ? ['max_value' => $field->max] : [] ),
        };
    }
}
