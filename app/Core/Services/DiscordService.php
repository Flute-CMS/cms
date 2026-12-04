<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Auth\SocialTokens;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Resilience\OutboundHttp;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class DiscordService
{
    protected const BASE_URL = 'https://discord.com/api/v10';

    private Client $client;

    public function __construct(?Client $client = null)
    {
        $proxyConfig = [];

        if ($client === null) {
            $social = $this->getSocialNetworkByKey('Discord');
            if ($social) {
                $proxyConfig = $social->getGuzzleProxyConfig();
            }
        }

        // Budgets and the shared circuit breaker come from config/resilience.php
        // ('discord_bot'); an open breaker surfaces as a ConnectException — the
        // same failure mode as a network timeout today.
        $this->client = $client ?? OutboundHttp::client('discord_bot', $proxyConfig);
    }

    public function clearRoles(User $user): void
    {
        $this->linkRoles($user, []);
    }

    public function linkRoles(User $user, array $roles = []): bool
    {
        if (!config('app.discord_link_roles')) {
            return true;
        }

        $discordInfo = $this->getDiscordInfo();

        if (!$discordInfo) {
            return false;
        }

        try {
            if (!empty($discordInfo['token']) && !empty($discordInfo['guild_id'])) {
                return $this->linkRolesViaBot($user, $roles, $discordInfo);
            }

            return $this->linkRolesViaRoleConnections($user, $roles, $discordInfo);
        } catch (\Throwable $e) {
            // Role sync is a fire-and-forget side effect: a Discord outage or an
            // open circuit breaker (ConnectException, uncaught by the helpers'
            // ClientException clauses) must not break a login/registration that
            // has already been committed.
            logs()->error($e);

            return false;
        }
    }

    public function registerMetadata(): bool
    {
        if (!config('app.discord_link_roles')) {
            return false;
        }

        if (cache()->has('flute.discord_roles_metadata')) {
            return true;
        }

        $discordInfo = $this->getDiscordInfo();

        if (!$discordInfo) {
            return false;
        }

        $url = "https://discord.com/api/v10/applications/{$discordInfo['id']}/role-connections/metadata";

        try {
            $response = $this->client->request('PUT', $url, [
                'headers' => [
                    'Authorization' => 'Bot ' . $discordInfo['token'],
                    'Accept' => 'application/json',
                ],
                'json' => [
                    [
                        'key' => 'role_id',
                        'name' => __('def.discord_role_id'),
                        'description' => __('def.discord_role_desc'),
                        'type' => 2,
                    ],
                ],
            ]);
        } catch (ClientException $e) {
            logs()->error($e);

            return false;
        }

        cache()->set('flute.discord_roles_metadata', 'true');

        return $response->getStatusCode() === 200;
    }

    /**
     * Sync roles using Discord Role Connections (user OAuth access token)
     */
    protected function linkRolesViaRoleConnections(User $user, array $roles, array $discordInfo): bool
    {
        $clientId = $discordInfo['id'];
        $url = self::BASE_URL . "/users/@me/applications/{$clientId}/role-connection";
        $accessToken = $this->getUserAccessToken($user);

        if (!$accessToken) {
            return false;
        }

        // Each PUT overwrites the entire metadata, so only the last role matters.
        // Send a single request instead of looping with sleep(5) per role.
        $lastRole = !empty($roles) ? end($roles) : null;
        $roleId = $lastRole ? $lastRole->id : 0;

        try {
            $this->client->request('PUT', $url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Accept' => 'application/json',
                ],
                'json' => [
                    'platform_name' => config('app.name'),
                    'metadata' => [
                        'role_id' => $roleId,
                    ],
                ],
            ]);
        } catch (ClientException $e) {
            logs()->error($e);

            if (is_debug()) {
                throw $e;
            }
        }

        return true;
    }

    /**
     * Sync roles using Bot token at Guild level
     */
    protected function linkRolesViaBot(User $user, array $roles, array $discordInfo): bool
    {
        $guildId = $discordInfo['guild_id'];
        $botToken = $discordInfo['token'];

        $userSocial = $user->getSocialNetwork('Discord');
        if (!$userSocial) {
            return false;
        }

        $discordUserId = $userSocial->value;

        $rolesMap = isset($discordInfo['roles_map']) && is_array($discordInfo['roles_map'])
            ? $discordInfo['roles_map']
            : [];

        $targetGuildRoleIds = [];
        foreach ($roles as $role) {
            $fluteRoleId = $role->id;
            if (isset($rolesMap[$fluteRoleId])) {
                $targetGuildRoleIds[] = (string) $rolesMap[$fluteRoleId];
            }
        }

        $targetGuildRoleIds = array_values(array_unique($targetGuildRoleIds));

        $currentRoles = [];

        try {
            $response = $this->client->request('GET', self::BASE_URL . "/guilds/{$guildId}/members/{$discordUserId}", [
                'headers' => [
                    'Authorization' => 'Bot ' . $botToken,
                    'Accept' => 'application/json',
                ],
            ]);
            $data = json_decode($response->getBody()->getContents(), true);
            $currentRoles = isset($data['roles']) && is_array($data['roles']) ? $data['roles'] : [];
        } catch (ClientException $e) {
            if ($e->getResponse()->getStatusCode() === 404) {
                logs()->warning(
                    'Discord member not found in guild for user #'
                    . $user->id
                    . ' (Discord ID '
                    . $discordUserId
                    . '). Skipping bot role sync.',
                );

                return false;
            }
            logs()->error($e);
            if (is_debug()) {
                throw $e;
            }
        }

        $managedRoleIds = array_values(array_unique(array_map('strval', array_values($rolesMap))));
        $currentManaged = array_values(array_intersect($currentRoles, $managedRoleIds));
        $toAdd = array_values(array_diff($targetGuildRoleIds, $currentManaged));
        $toRemove = array_values(array_diff($currentManaged, $targetGuildRoleIds));

        foreach ($toRemove as $discordRoleId) {
            try {
                $this->client->request(
                    'DELETE',
                    self::BASE_URL . "/guilds/{$guildId}/members/{$discordUserId}/roles/{$discordRoleId}",
                    [
                        'headers' => [
                            'Authorization' => 'Bot ' . $botToken,
                            'Accept' => 'application/json',
                        ],
                    ],
                );
                usleep(250000);
            } catch (ClientException $e) {
                $this->roleWriteFailed($e, $discordRoleId);
            }
        }

        foreach ($toAdd as $discordRoleId) {
            try {
                $this->client->request(
                    'PUT',
                    self::BASE_URL . "/guilds/{$guildId}/members/{$discordUserId}/roles/{$discordRoleId}",
                    [
                        'headers' => [
                            'Authorization' => 'Bot ' . $botToken,
                            'Accept' => 'application/json',
                        ],
                    ],
                );
                usleep(250000);
            } catch (ClientException $e) {
                $this->roleWriteFailed($e, $discordRoleId);
            }
        }

        return true;
    }

    /** A 403 is the server's setup, not a fault here: say what to change instead of logging a stack per role. */
    private function roleWriteFailed(ClientException $e, string $discordRoleId): void
    {
        if ($e->getResponse()->getStatusCode() === 403) {
            logs()->warning(
                'Discord bot may not change role '
                . $discordRoleId
                . ': give it the Manage Roles permission and move its own role above the roles it hands out.',
            );

            return;
        }

        logs()->error($e);
        if (is_debug()) {
            throw $e;
        }
    }

    protected function getDiscordInfo(): ?array
    {
        $socialNetwork = $this->getSocialNetworkByKey('Discord');

        if (!$socialNetwork) {
            return null;
        }

        $settings = $socialNetwork->getSettings();

        if (!isset($settings['token'])) {
            return null;
        }

        return $settings;
    }

    protected function getUserAccessToken(User $user): ?string
    {
        return app(SocialTokens::class)->accessToken($user, 'Discord');
    }

    protected function getSocialNetworkByKey(string $key): ?SocialNetwork
    {
        return SocialNetwork::findOne(['key' => $key]);
    }
}
