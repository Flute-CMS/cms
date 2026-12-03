<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Support;

use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;

/**
 * Where the Discord bot setup stands, from the stored state and the last kept check.
 */
final class DiscordState
{
    public const URL = '/admin/discord';

    public const STEPS = ['app', 'bot', 'server', 'commands', 'done'];

    public static function stepUrl(string $step): string
    {
        return (string) url(self::URL . '?step=' . $step);
    }

    /** The first step that still has something to do. */
    public static function reached(): string
    {
        $settings = DiscordApi::settings();

        return match (true) {
            $settings['application_id'] === '' => 'app',
            $settings['token'] === '' || self::has('token_fail') || self::has('app_mismatch') => 'bot',
            $settings['guild_id'] === '' || self::has('guild_fail') => 'server',
            !self::has('endpoint_ok') || !self::has('commands_ok') => 'commands',
            default => 'done',
        };
    }

    /** The asked step when the setup has got that far, else the step it stopped at. */
    public static function step(string $asked): string
    {
        $reached = self::reached();
        $order = array_flip(self::STEPS);

        return isset($order[$asked]) && $order[$asked] <= $order[$reached] ? $asked : $reached;
    }

    /** True when the last check produced the row with this code (`token_ok`, `guild_fail`, …). */
    public static function has(string $label): bool
    {
        return DiscordChecks::find($label) !== null;
    }

    public static function botName(): string
    {
        return (string) ( DiscordChecks::find('token_ok')['params'][':bot'] ?? '' );
    }

    public static function serverName(): string
    {
        return (string) ( DiscordChecks::find('guild_ok')['params'][':server'] ?? '' );
    }

    /** One status line for the done step: [tone, text key]. */
    public static function health(): array
    {
        $statuses = array_column(DiscordChecks::stored(), 'status');

        return match (true) {
            in_array('fail', $statuses, true) => ['danger', 'admin-discord.done.broken'],
            in_array('warn', $statuses, true) => ['warning', 'admin-discord.done.partial'],
            default => ['success', 'admin-discord.done.working'],
        };
    }

    /**
     * Servers the bot has been added to, asked from Discord now.
     *
     * @return array<string, string> server id => name
     */
    public static function servers(): array
    {
        try {
            $guilds = (array) DiscordApi::configured()->call('GET', '/users/@me/guilds');
        } catch (DiscordApiException) {
            return [];
        }

        $servers = [];
        foreach ($guilds as $guild) {
            if (is_array($guild) && isset($guild['id'])) {
                $servers[(string) $guild['id']] = (string) ( $guild['name'] ?? $guild['id'] );
            }
        }

        return $servers;
    }

    /** The link that adds the bot to a server: commands, direct messages and role management. */
    public static function inviteUrl(): string
    {
        return 'https://discord.com/oauth2/authorize?'
        . http_build_query([
            'client_id' => DiscordApi::settings()['application_id'],
            'scope' => 'bot applications.commands',
            // Manage Roles + Send Messages
            'permissions' => '268437504',
        ]);
    }
}
