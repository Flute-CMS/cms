<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Database\Entities\Server;
use InvalidArgumentException;

/**
 * Per-server pull token for the companion plugin. Only its sha256 is stored, the plaintext is shown once; reset rotates it, revoke disables pulling.
 */
final class ServerConnectTokenService
{
    private const PREFIX = 'flute_srv_';
    private const FEED_PURPOSE = '/^[a-z][a-z0-9_]*(\\.[a-z0-9_]+)+$/';

    /**
     * Rotate the server's pull token. Returns the plaintext once — it cannot be
     * recovered afterwards, only reset again.
     */
    public function reset(Server $server): string
    {
        $plain = $this->mint();
        $this->activate($server, $plain);

        return $plain;
    }

    /**
     * A fresh plaintext token that is NOT stored yet — the old one keeps
     * working until {@see activate()}. Lets a caller hand the token to the
     * plugin first and only swap once the hand-over succeeded.
     */
    public function mint(): string
    {
        return self::PREFIX . bin2hex(random_bytes(24));
    }

    public function activate(Server $server, string $plain): void
    {
        $server->connect_token = $this->hash($plain);
        $server->connect_key_id = LinkSignature::keyId($server->connect_token);
        $server->connect_token_prefix = substr($plain, 0, strlen(self::PREFIX) + 6);
        $server->saveOrFail();
    }

    /** The server a request names ({@see LinkSignature::HEADER_KEY}); the caller still checks the signature. */
    public function resolveKeyId(string $keyId): ?Server
    {
        if (preg_match('/^[0-9a-f]{32}$/', $keyId) !== 1) {
            return null;
        }

        $server = rep(Server::class)->select()->where('connect_key_id', $keyId)->fetchOne();

        return $server instanceof Server && $this->hasToken($server) ? $server : null;
    }

    /**
     * Read-only key of one feed of this server (`mymodule.admins`), for a game that
     * fetches a file by URL and cannot send the token. Derived from the token, so a
     * reset or revoke kills it; it never authorizes a write.
     */
    public function feedKey(Server $server, string $purpose): string
    {
        if (!$this->hasToken($server) || preg_match(self::FEED_PURPOSE, $purpose) !== 1) {
            throw new InvalidArgumentException('A feed key needs a linked server and a "<module>.<name>" purpose.');
        }

        return hash_hmac('sha256', 'feed:' . $purpose, (string) $server->connect_token);
    }

    public function resolveFeed(string $key, string $purpose): ?Server
    {
        if (preg_match('/^[0-9a-f]{64}$/', $key) !== 1 || preg_match(self::FEED_PURPOSE, $purpose) !== 1) {
            return null;
        }

        // ponytail: scans the linked servers (tens); put the server id in the key if that ever grows.
        foreach (rep(Server::class)->select()->where('connect_token', '!=', null)->fetchAll() as $server) {
            if ($this->hasToken($server) && hash_equals($this->feedKey($server, $purpose), $key)) {
                return $server;
            }
        }

        return null;
    }

    public function revoke(Server $server): void
    {
        $server->connect_token = null;
        $server->connect_key_id = null;
        $server->connect_token_prefix = null;
        $server->saveOrFail();
    }

    public function hasToken(Server $server): bool
    {
        return $server->connect_token !== null && $server->connect_token !== '';
    }

    private function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
