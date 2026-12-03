<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Players\SteamId;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Claimed queue rows to wire commands; placeholders are substituted here, so plugins execute text as is.
 */
final class LinkCommands
{
    /**
     * @param array<string, mixed> $row raw `command_deliveries` row
     * @return array<string, mixed>
     */
    public static function toWire(array $row, ?int $userId = null): array
    {
        $identity = isset($row['identity_type'], $row['identity_value'])
            ? new IdentityRef((string) $row['identity_type'], (string) $row['identity_value'])
            : null;
        $payload = is_string($row['payload'] ?? null)
            ? (array) json_decode($row['payload'], true)
            : (array) ( $row['payload'] ?? [] );
        $vars = self::placeholders((int) $row['id'], $identity, $row['player_name'] ?? null, $userId);
        $isAction = ( $row['kind'] ?? CommandDelivery::KIND_RAW ) === CommandDelivery::KIND_ACTION;
        $args = $isAction ? self::substitute((array) ( $payload['args'] ?? [] ), $vars) : [];

        return [
            'id' => (int) $row['id'],
            'claim_token' => (string) $row['claim_token'],
            'kind' => $isAction ? CommandDelivery::KIND_ACTION : CommandDelivery::KIND_RAW,
            'command' => $isAction ? null : self::fill((string) $row['command'], $vars),
            'action' => $isAction ? (string) $row['command'] : null,
            'args' => $args === [] ? (object) [] : $args,
            'player' => $identity === null
                ? null
                : [
                    'identity' => LinkIdentity::toWire($identity),
                    'name' => $row['player_name'] ?? null,
                ],
            'require_online' => (bool) ( $row['require_online'] ?? false ),
            'delay' => max(0, (int) ( $payload['delay'] ?? 0 )),
            'expires_at' => self::iso($row['expires_at'] ?? null),
            'attempt' => (int) ( $row['attempts'] ?? 1 ),
        ];
    }

    /** @return array<string, string> */
    public static function placeholders(int $commandId, ?IdentityRef $identity, ?string $name, ?int $userId): array
    {
        $steam64 = $identity?->type === PlayerIdentity::TYPE_STEAM ? $identity->value : '';
        $accountId = $steam64 !== '' ? SteamId::accountId($steam64) : null;
        $name ??= $identity->value ?? '';

        return array_map(self::clean(...), [
            '{player}' => $name,
            '{name}' => $name,
            '{uuid}' => in_array(
                $identity?->type,
                [PlayerIdentity::TYPE_MINECRAFT, PlayerIdentity::TYPE_MINECRAFT_OFFLINE],
                true,
            )
                ? $identity->value
                : '',
            '{steamid}' => $steam64,
            // A non-Steam client has no SteamID64, but its authid is what the server's admin plugins key by.
            '{steam2}' => match (true) {
                $steam64 !== '' => (string) SteamId::toSteam2($steam64),
                $identity?->type === PlayerIdentity::TYPE_STEAM_OFFLINE => $identity->value,
                default => '',
            },
            '{steam32}' => $accountId !== null ? '[U:1:' . $accountId . ']' : '',
            '{user_id}' => $userId !== null ? (string) $userId : '',
            '{command_id}' => (string) $commandId,
        ]);
    }

    /** Values land inside console commands: quotes, separators and control chars must not survive. */
    public static function clean(string $value): string
    {
        return (string) preg_replace('/["\';\\\\`\x00-\x1F\x7F]/u', '', $value);
    }

    /**
     * A name outside the template's double quotes is one argument: its spaces become `_`, so a nick cannot add arguments.
     *
     * @param array<string, string> $vars
     */
    public static function fill(string $template, array $vars): string
    {
        $bare = $vars;
        foreach (['{player}', '{name}'] as $key) {
            if (isset($bare[$key])) {
                $bare[$key] = (string) preg_replace('/\s+/u', '_', $bare[$key]);
            }
        }

        $parts = explode('"', $template);
        foreach ($parts as $i => $part) {
            $parts[$i] = strtr($part, ( $i % 2 ) === 0 ? $bare : $vars);
        }

        return implode('"', $parts);
    }

    /**
     * @param array<mixed> $args
     * @param array<string, string> $vars
     * @return array<mixed>
     */
    private static function substitute(array $args, array $vars): array
    {
        foreach ($args as $key => $value) {
            if (is_string($value)) {
                $args[$key] = strtr($value, $vars);
            } elseif (is_array($value)) {
                $args[$key] = self::substitute($value, $vars);
            }
        }

        return $args;
    }

    private static function iso(mixed $value): ?string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format(DATE_ATOM);
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        return ( new DateTimeImmutable($value, new DateTimeZone('UTC')) )->format(DATE_ATOM);
    }
}
