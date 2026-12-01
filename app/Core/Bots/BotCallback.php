<?php

declare(strict_types = 1);

namespace Flute\Core\Bots;

/**
 * What a button carries back within the 64-byte callback limit; a longer payload is parked in the cache and the button carries a ticket.
 */
final class BotCallback
{
    /** Sentinel button name, decoded as a null button. */
    public const RUN = 'run';

    private const LIMIT = 64;

    private const TTL = 3600;

    /** @param array<string, string> $args */
    public static function encode(string $command, string $button, array $args = []): string
    {
        $data = 'b:' . $command . ':' . $button . ( $args === [] ? '' : ':' . http_build_query($args) );
        if (strlen($data) <= self::LIMIT) {
            return $data;
        }

        $ticket = bin2hex(random_bytes(12));
        cache()->set('bots.callback.' . $ticket, ['c' => $command, 'b' => $button, 'a' => $args], self::TTL);

        return 't:' . $ticket;
    }

    /** @return ?array{command: string, button: ?string, args: array<string, string>} null = not ours or expired */
    public static function decode(string $data): ?array
    {
        if (str_starts_with($data, 't:')) {
            $stored = preg_match('/\At:[0-9a-f]{24}\z/', $data) === 1
                ? cache()->get('bots.callback.' . substr($data, 2))
                : null;

            return is_array($stored) ? self::shape($stored['c'] ?? '', $stored['b'] ?? '', $stored['a'] ?? []) : null;
        }

        $parts = explode(':', $data, 4);
        if (count($parts) < 3 || $parts[0] !== 'b') {
            return null;
        }
        $args = [];
        parse_str($parts[3] ?? '', $args);

        return self::shape($parts[1], $parts[2], $args);
    }

    /** @return ?array{command: string, button: ?string, args: array<string, string>} */
    private static function shape(mixed $command, mixed $button, mixed $args): ?array
    {
        if (
            !is_string($command)
            || !is_string($button)
            || preg_match('/\A[a-z0-9_]{1,32}\z/', $command) !== 1
            || preg_match('/\A[a-z0-9_]{1,24}\z/', $button) !== 1
        ) {
            return null;
        }

        $clean = [];
        foreach (is_array($args) ? $args : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $clean[$key] = (string) $value;
            }
        }

        return ['command' => $command, 'button' => $button === self::RUN ? null : $button, 'args' => $clean];
    }
}
