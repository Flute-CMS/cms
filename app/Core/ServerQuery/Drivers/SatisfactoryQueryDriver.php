<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Support\ByteReader;
use Flute\Core\ServerQuery\Support\GameText;
use Flute\Core\ServerQuery\Transport\HostLookup;
use Flute\Core\ServerQuery\Transport\HttpJson;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * @link https://satisfactory.wiki.gg/wiki/Dedicated_servers/Lightweight_Query_API
 */
class SatisfactoryQueryDriver implements QueryDriverInterface
{
    private const MAGIC = "\xD5\xF6";

    private const POLL = "\x00\x01";

    private const STATES = ['offline', 'idle', 'loading', 'playing'];

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $cookie = random_bytes(8);
        $reply = UdpSocket::open($ip, $port, $timeout)->request(
            self::MAGIC . self::POLL . $cookie . "\x01",
            static fn(string $p): bool => str_starts_with($p, self::MAGIC . "\x01") && substr($p, 4, 8) === $cookie,
        );
        $result = self::parseState($reply);

        try {
            self::addGameState($result, self::gameState(
                $ip,
                $port,
                $timeout,
                (string) ( $settings[GameCatalog::TOKEN_SETTING] ?? '' ),
            ));
        } catch (QueryFailure) {
            // Without the API the status still stands; players stay unknown.
            return $result;
        }

        return $result;
    }

    /** Server state answer: magic, type, version, cookie (8), state, net CL (u32), flags (u64), sub-states, name. */
    public static function parseState(string $reply): QueryResult
    {
        if (!str_starts_with($reply, self::MAGIC . "\x01") || strlen($reply) < 26) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        $reader = new ByteReader(substr($reply, 12));
        $state = $reader->uint8();
        $build = $reader->uint32le();
        $reader->skip(8);
        $reader->skip($reader->uint8() * 3);

        $result = new QueryResult();
        $result->online = true;
        $result->hostname = GameText::strip($reader->bytes($reader->uint16le()));
        $result->version = (string) $build;
        $result->additional = ['state' => self::STATES[$state] ?? (string) $state];

        return $result;
    }

    /** @param array<array-key, mixed> $data the `QueryServerState` answer */
    public static function addGameState(QueryResult $result, array $data): void
    {
        $state = $data['data']['serverGameState'] ?? null;
        if (!is_array($state)) {
            return;
        }

        $result->players = (int) ( $state['numConnectedPlayers'] ?? 0 );
        $result->maxPlayers = (int) ( $state['playerLimit'] ?? 0 );
        $result->map = isset($state['activeSessionName'])
            ? GameText::strip((string) $state['activeSessionName'])
            : null;
        $result->additional['tech_tier'] = $state['techTier'] ?? null;
        $result->additional['paused'] = $state['isGamePaused'] ?? null;
    }

    /**
     * Servers ship a self-signed certificate, so this one call skips TLS verification; it only ever goes to the
     * address the admin saved.
     *
     * @return array<array-key, mixed>
     */
    private static function gameState(string $ip, int $port, int $timeout, string $token): array
    {
        $url = 'https://' . HostLookup::bracket($ip) . ':' . $port . '/api/v1';

        // The certificate is self-signed and cannot be verified, so the saved token goes out only when a
        // passwordless client login is closed: an interceptor would see a one-off client token, not the admin's.
        try {
            $login = HttpJson::request(
                $url,
                $timeout,
                [],
                ['function' => 'PasswordlessLogin', 'data' => ['MinimumPrivilegeLevel' => 'Client']],
                insecure: true,
            );
            $token = (string) ( $login['data']['authenticationToken'] ?? '' ) ?: $token;
        } catch (QueryFailure $e) {
            if ($token === '') {
                throw $e;
            }
        }

        if ($token === '') {
            throw new QueryFailure(QueryResult::ERROR_NEEDS_SETTING);
        }

        return HttpJson::request(
            $url,
            $timeout,
            ['Authorization' => 'Bearer ' . $token],
            ['function' => 'QueryServerState'],
            insecure: true,
        );
    }
}
