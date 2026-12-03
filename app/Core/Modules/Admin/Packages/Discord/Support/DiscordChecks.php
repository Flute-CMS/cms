<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Support;

use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Bots\Discord\DiscordCommandSync;
use Flute\Core\Bots\Values\BotRequest;

/**
 * Asks Discord where the bot stands (POST only) and keeps the answer, so the
 * page reads it without a request to Discord on every GET.
 */
final class DiscordChecks
{
    public const ENDPOINT = '/discord/interactions';

    private const KEY = 'discord.setup.result';

    private const T = 'admin-discord.checks.';

    /** @return list<array{label: string, status: string, detail: string, params: array<string, string>}> */
    public static function run(): array
    {
        $settings = DiscordApi::settings();
        $api = DiscordApi::configured();

        try {
            $app = (array) $api->call('GET', '/applications/@me');
        } catch (DiscordApiException $e) {
            return self::keep([self::row('token_fail', 'fail', '', [], $e)]);
        }

        $rows = [self::row('token_ok', 'ok', '', [':bot' => (string) ( $app['name'] ?? '' )])];
        $sameApp = (string) ( $app['id'] ?? '' ) === $settings['application_id'];
        if (!$sameApp) {
            $rows[] = self::row($settings['application_id'] === '' ? 'app_missing' : 'app_mismatch', 'fail');
        }

        $rows[] = self::guild($api, $settings['guild_id']);

        // The application's own key is the only one its requests can be signed with.
        $verifyKey = strtolower((string) ( $app['verify_key'] ?? '' ));
        if ($settings['public_key'] === '' && $verifyKey !== '') {
            ( new DiscordProbe() )->saveKeys(null, $settings['guild_id'], $verifyKey);
            $settings['public_key'] = $verifyKey;
        }
        $rows[] = match (true) {
            $settings['public_key'] === '' => self::row('key_missing', 'fail'),
            $verifyKey !== '' && $verifyKey !== $settings['public_key'] => self::row('key_mismatch', 'fail'),
            default => self::row('key_ok', 'ok'),
        };

        $endpoint = (string) ( $app['interactions_endpoint_url'] ?? '' );
        $rows[] = match (true) {
            $endpoint === (string) url(self::ENDPOINT) => self::row('endpoint_ok', 'ok'),
            $endpoint === '' => self::row('endpoint_none', 'warn'),
            default => self::row('endpoint_other', 'warn', $endpoint),
        };

        if ($sameApp) {
            $rows[] = self::commands($api, $settings['application_id'], $settings['guild_id']);
        }

        return self::keep($rows);
    }

    public static function message(DiscordApiException $e): string
    {
        return self::worded($e->reason, $e->getMessage());
    }

    /**
     * The rows as kept: labels and errors are codes, worded only by {@see rows()}.
     *
     * @return list<array<string, mixed>>
     */
    public static function stored(): array
    {
        $rows = cache()->get(self::KEY);

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    /** The kept row with this label code, or null. */
    public static function find(string $label): ?array
    {
        foreach (self::stored() as $row) {
            if (( $row['label'] ?? null ) === $label) {
                return $row;
            }
        }

        return null;
    }

    /** What a kept row says below its label, in the reader's language. */
    public static function detail(array $row): string
    {
        $error = $row['error'] ?? null;

        return is_array($error)
            ? self::worded((string) ( $error[0] ?? '' ), (string) ( $error[1] ?? '' ))
            : (string) ( $row['detail'] ?? '' );
    }

    /** @return list<array<string, mixed>> rows of the `wizard-checks` component */
    public static function rows(): array
    {
        $rows = self::stored();
        if ($rows === []) {
            return [['label' => __(self::T . 'not_checked'), 'status' => 'skip']];
        }

        return array_map(static fn(array $row): array => [
            'label' => __(self::T . $row['label'], (array) ( $row['params'] ?? [] )),
            'status' => $row['status'],
            'detail' => self::detail($row),
        ], $rows);
    }

    private static function worded(string $reason, string $message): string
    {
        return (string) (
            $reason === DiscordApiException::API
                ? __('admin-discord.errors.api', [':message' => $message])
                : __('admin-discord.errors.' . $reason)
        );
    }

    /** @return array{label: string, status: string, detail: string, params: array<string, string>} */
    private static function guild(DiscordApi $api, string $guildId): array
    {
        if ($guildId === '') {
            return self::row('guild_none', 'warn');
        }

        try {
            $guild = (array) $api->call('GET', '/guilds/' . rawurlencode($guildId));
        } catch (DiscordApiException $e) {
            return self::row('guild_fail', 'fail', '', [], $e);
        }

        return self::row('guild_ok', 'ok', '', [':server' => (string) ( $guild['name'] ?? $guildId )]);
    }

    /** @return array{label: string, status: string, detail: string, params: array<string, string>} */
    private static function commands(DiscordApi $api, string $applicationId, string $guildId): array
    {
        try {
            $remote = (array) $api->call('GET', DiscordCommandSync::path($applicationId, $guildId));
        } catch (DiscordApiException $e) {
            return self::row('commands_fail', 'fail', '', [], $e);
        }

        $registered = array_column(array_filter($remote, is_array(...)), 'name');
        $expected = array_column(app(BotCommands::class)->listed(BotRequest::DISCORD), 'name');
        sort($registered);
        sort($expected);

        return match (true) {
            $registered === $expected => self::row('commands_ok', 'ok', '', [':count' => (string) count($expected)]),
            $registered === [] => self::row('commands_none', 'warn'),
            default => self::row('commands_stale', 'warn'),
        };
    }

    /**
     * @param array<string, string> $params
     * @return array{label: string, status: string, detail: string, params: array<string, string>}
     */
    private static function row(
        string $label,
        string $status,
        string $detail = '',
        array $params = [],
        ?DiscordApiException $error = null,
    ): array {
        return [
            'label' => $label,
            'status' => $status,
            'detail' => $detail,
            'params' => $params,
            // Kept as codes: the cache outlives the admin who ran the check, and the next one may read another language.
            'error' => $error !== null ? [$error->reason, $error->getMessage()] : null,
        ];
    }

    /**
     * @param list<array{label: string, status: string, detail: string, params: array<string, string>}> $rows
     * @return list<array{label: string, status: string, detail: string, params: array<string, string>}>
     */
    private static function keep(array $rows): array
    {
        cache()->set(self::KEY, $rows, 30 * 86400);

        return $rows;
    }
}
