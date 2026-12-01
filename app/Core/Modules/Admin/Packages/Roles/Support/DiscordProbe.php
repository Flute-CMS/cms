<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Resilience\OutboundHttp;
use GuzzleHttp\Client;
use Throwable;

/**
 * Read-only health check of what role sync needs at runtime: bot token, bot in the guild, mapped roles, and the bot's highest role above every managed role.
 */
final class DiscordProbe
{
    private const BASE_URL = 'https://discord.com/api/v10';

    /**
     * Static configuration picture, no network. The token never leaves this class: callers only learn whether one is stored.
     *
     * @return array{available:bool,mode:string,guildId:string,hasToken:bool,mapped:int,total:int}
     */
    public function status(): array
    {
        $settings = $this->settings();

        $token = isset($settings['token']) && is_string($settings['token']) ? trim($settings['token']) : '';
        $guildId = isset($settings['guild_id']) && is_scalar($settings['guild_id'])
            ? trim((string) $settings['guild_id'])
            : '';

        $mode = 'none';
        if ($token !== '' && $guildId !== '') {
            $mode = 'bot';
        } elseif (!empty($settings['id'])) {
            $mode = 'connections';
        }

        return [
            'available' => $settings !== [],
            'mode' => $mode,
            'guildId' => $guildId,
            'hasToken' => $token !== '',
            'mapped' => count($this->map()),
            'total' => (int) Role::query()->count(),
        ];
    }

    /**
     * Stores the bot credentials. An empty token keeps the stored one, since the field renders blank; an empty guild id clears it.
     * The public key and the proxy follow the guild id's rule; null leaves them as stored.
     */
    public function saveKeys(?string $token, ?string $guildId, ?string $publicKey = null, ?string $proxy = null): void
    {
        $social = $this->social();
        if ($social === null) {
            return;
        }

        $settings = $social->settings;
        if (!isset($settings['keys']) || !is_array($settings['keys'])) {
            $settings['keys'] = [];
        }

        $token = $token !== null ? trim($token) : '';
        if ($token !== '') {
            $settings['keys']['token'] = $token;
        }

        $guildId = $guildId !== null ? trim($guildId) : '';
        if ($guildId === '') {
            unset($settings['keys']['guild_id']);
        } else {
            $settings['keys']['guild_id'] = $guildId;
        }

        if ($publicKey !== null && trim($publicKey) === '') {
            unset($settings['keys']['public_key']);
        } elseif ($publicKey !== null) {
            $settings['keys']['public_key'] = trim($publicKey);
        }

        if ($proxy !== null && trim($proxy) === '') {
            unset($settings['proxy']);
        } elseif ($proxy !== null) {
            $settings['proxy'] = trim($proxy);
        }

        $social->settings = $settings;
        $social->save();
    }

    /**
     * Flute role id => Discord role id, as DiscordService reads it.
     *
     * @return array<int,string>
     */
    public function map(): array
    {
        $raw = $this->settings()['roles_map'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $map = [];
        foreach ($raw as $roleId => $discordId) {
            if (is_scalar($discordId) && (string) $discordId !== '') {
                $map[(int) $roleId] = (string) $discordId;
            }
        }

        return $map;
    }

    /**
     * Live check; each step is reported separately so a half-broken setup shows which half.
     *
     * @return array{ok:bool,mode:string,checks:list<array{key:string,state:string,detail:string}>,roles:array<string,array{name:string,position:int,managed:bool}>}
     */
    public function probe(): array
    {
        $status = $this->status();
        $settings = $this->settings();
        $checks = [];
        $roles = [];

        if ($status['mode'] === 'none') {
            return [
                'ok' => false,
                'mode' => 'none',
                'checks' => [['key' => 'config', 'state' => 'fail', 'detail' => '']],
                'roles' => [],
            ];
        }

        if ($status['mode'] === 'connections') {
            // No bot token: only role-connection metadata is pushed, which Discord evaluates on the user's side.
            return [
                'ok' => true,
                'mode' => 'connections',
                'checks' => [['key' => 'connections', 'state' => 'warn', 'detail' => '']],
                'roles' => [],
            ];
        }

        $token = (string) $settings['token'];
        $guildId = (string) $status['guildId'];
        $client = $this->client();

        $bot = $this->get($client, '/users/@me', $token);
        if ($bot['ok'] !== true) {
            $checks[] = ['key' => 'token', 'state' => 'fail', 'detail' => $bot['error']];

            return ['ok' => false, 'mode' => 'bot', 'checks' => $checks, 'roles' => []];
        }
        $checks[] = [
            'key' => 'token',
            'state' => 'ok',
            'detail' => (string) ( $bot['data']['username'] ?? '' ),
        ];

        $guild = $this->get($client, "/guilds/{$guildId}", $token);
        if ($guild['ok'] !== true) {
            $checks[] = ['key' => 'guild', 'state' => 'fail', 'detail' => $guild['error']];

            return ['ok' => false, 'mode' => 'bot', 'checks' => $checks, 'roles' => []];
        }
        $checks[] = ['key' => 'guild', 'state' => 'ok', 'detail' => (string) ( $guild['data']['name'] ?? $guildId )];

        $roleList = $this->get($client, "/guilds/{$guildId}/roles", $token);
        if ($roleList['ok'] !== true) {
            $checks[] = ['key' => 'roles', 'state' => 'fail', 'detail' => $roleList['error']];

            return ['ok' => false, 'mode' => 'bot', 'checks' => $checks, 'roles' => []];
        }

        foreach ((array) $roleList['data'] as $role) {
            if (!is_array($role) || !isset($role['id'])) {
                continue;
            }
            $roles[(string) $role['id']] = [
                'name' => (string) ( $role['name'] ?? $role['id'] ),
                'position' => (int) ( $role['position'] ?? 0 ),
                'managed' => (bool) ( $role['managed'] ?? false ),
            ];
        }
        uasort($roles, static fn(array $a, array $b): int => $b['position'] <=> $a['position']);
        $checks[] = ['key' => 'roles', 'state' => 'ok', 'detail' => (string) count($roles)];

        // The bot can only hand out roles strictly below its own highest one.
        $self = $this->get($client, "/guilds/{$guildId}/members/@me", $token);
        $botTop = null;
        if ($self['ok'] === true) {
            foreach ((array) ( $self['data']['roles'] ?? [] ) as $roleId) {
                $position = $roles[(string) $roleId]['position'] ?? null;
                if ($position !== null && ( $botTop === null || $position > $botTop )) {
                    $botTop = $position;
                }
            }
        }

        $map = $this->map();
        $missing = [];
        $tooHigh = [];
        foreach ($map as $discordId) {
            if (!isset($roles[$discordId])) {
                $missing[] = $discordId;
                continue;
            }
            if ($botTop !== null && $roles[$discordId]['position'] >= $botTop) {
                $tooHigh[] = $roles[$discordId]['name'];
            }
        }

        $checks[] = [
            'key' => 'mapping',
            'state' => $map === [] ? 'warn' : ( $missing === [] ? 'ok' : 'fail' ),
            'detail' => $missing === [] ? (string) count($map) : implode(', ', $missing),
        ];

        $checks[] = [
            'key' => 'hierarchy',
            'state' => $tooHigh === [] ? 'ok' : 'fail',
            'detail' => implode(', ', $tooHigh),
        ];

        $ok = true;
        foreach ($checks as $check) {
            if ($check['state'] === 'fail') {
                $ok = false;
            }
        }

        return ['ok' => $ok, 'mode' => 'bot', 'checks' => $checks, 'roles' => $roles];
    }

    /**
     * @return array{ok:bool,data:mixed,error:string}
     */
    private function get(Client $client, string $path, string $token): array
    {
        try {
            $response = $client->request('GET', self::BASE_URL . $path, [
                'headers' => [
                    'Authorization' => 'Bot ' . $token,
                    'Accept' => 'application/json',
                ],
            ]);
        } catch (Throwable $e) {
            $status = method_exists($e, 'getResponse') && $e->getResponse() !== null
                ? $e->getResponse()->getStatusCode()
                : 0;

            return ['ok' => false, 'data' => null, 'error' => $status > 0 ? 'HTTP ' . $status : $e->getMessage()];
        }

        $decoded = json_decode((string) $response->getBody(), true);

        return ['ok' => true, 'data' => $decoded, 'error' => ''];
    }

    private function client(): Client
    {
        $social = $this->social();

        return OutboundHttp::client('discord_bot', $social?->getGuzzleProxyConfig() ?? []);
    }

    /**
     * @return array<string,mixed>
     */
    private function settings(): array
    {
        return $this->social()?->getSettings() ?? [];
    }

    private function social(): ?SocialNetwork
    {
        return SocialNetwork::findOne(['key' => 'Discord']);
    }
}
