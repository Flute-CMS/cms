<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Support;

use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Throwable;

/** The server's roles a site role can be tied to: the `discord-roles` picker source. */
final class DiscordRoles
{
    private const TTL = 300;

    /** A failed read is remembered briefly, so a page of pickers does not wait for Discord once per field. */
    private const TTL_FAILED = 60;

    /**
     * Highest role first; `@everyone` (its id is the server's) and roles other
     * integrations own cannot be handed out, so they are left out.
     *
     * @return list<array{value: string, label: string, color: ?string}>
     * @throws DiscordApiException
     */
    public static function fetch(DiscordApi $api, string $guildId): array
    {
        $roles = array_values(array_filter(
            (array) $api->call('GET', '/guilds/' . $guildId . '/roles'),
            static fn(mixed $role): bool => (
                is_array($role)
                && is_scalar($role['id'] ?? null)
                && (string) $role['id'] !== $guildId
                && ( $role['managed'] ?? false ) !== true
            ),
        ));
        usort(
            $roles,
            static fn(array $a, array $b): int => (int) ( $b['position'] ?? 0 ) <=> (int) ( $a['position'] ?? 0 ),
        );

        return array_map(static function (array $role): array {
            $color = (int) ( $role['colors']['primary_color'] ?? $role['color'] ?? 0 );

            return [
                'value' => (string) $role['id'],
                'label' => (string) ( $role['name'] ?? $role['id'] ),
                'color' => $color > 0 ? sprintf('#%06x', $color & 0xFFFFFF) : null,
            ];
        }, $roles);
    }

    /** @return list<array{value: string, label: string, color: ?string}> empty while the bot is not set up or Discord is away */
    public static function options(): array
    {
        try {
            $settings = DiscordApi::settings();
            if ($settings['token'] === '' || !ctype_digit($settings['guild_id'])) {
                return [];
            }

            $key = 'discord.roles.' . $settings['guild_id'];
            $cached = cache()->get($key);
            if (is_array($cached)) {
                return array_values($cached);
            }

            try {
                $roles = self::fetch(DiscordApi::configured(), $settings['guild_id']);
                cache()->set($key, $roles, self::TTL);
            } catch (DiscordApiException $e) {
                logs()->warning('Discord roles were not read: ' . $e->getMessage());
                $roles = [];
                cache()->set($key, $roles, self::TTL_FAILED);
            }

            return $roles;
        } catch (Throwable $e) {
            logs()->warning('Discord roles source failed: ' . $e->getMessage());

            return [];
        }
    }

    public static function forget(string $guildId): void
    {
        cache()->delete('discord.roles.' . $guildId);
    }
}
