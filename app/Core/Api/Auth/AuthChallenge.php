<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Throwable;

/**
 * Stateless, tamper-proof 'second step pending' ticket for the API login flow (the API has no session).
 * Encrypted; pins the user, purpose, expiry and password fingerprint, so a captured ticket dies at exp or with the password.
 */
final class AuthChallenge
{
    private const PURPOSE = '2fa';

    /** Mint a challenge ticket for a user who still owes a second factor. */
    public static function issue(User $user, int $ttlSeconds): string
    {
        return encrypt()->encrypt([
            'p' => self::PURPOSE,
            'uid' => $user->id,
            'exp' => time() + max(1, $ttlSeconds),
            'fp' => AuthenticationService::passwordFingerprint((string) $user->password),
        ], true);
    }

    /** Resolve a ticket to its user id, or null when invalid/expired/forged. */
    public static function resolve(string $ticket): ?int
    {
        $data = self::read($ticket);

        return $data === null ? null : (int) $data['uid'];
    }

    /** The ticket was made for this account while it had the password it has now. */
    public static function boundTo(string $ticket, User $user): bool
    {
        $data = self::read($ticket);

        return (
            $data !== null
            && (int) $data['uid'] === $user->id
            && hash_equals(AuthenticationService::passwordFingerprint((string) $user->password), (string) $data['fp'])
        );
    }

    /** @return array{uid: mixed, exp: mixed, fp: mixed}|null */
    private static function read(string $ticket): ?array
    {
        if ($ticket === '') {
            return null;
        }

        try {
            $data = encrypt()->decrypt($ticket, true);
        } catch (Throwable) {
            return null;
        }

        if (
            !is_array($data)
            || ( $data['p'] ?? null ) !== self::PURPOSE
            || !isset($data['uid'], $data['exp'], $data['fp'])
            || (int) $data['exp'] < time()
        ) {
            return null;
        }

        return $data;
    }

    /** Stable id of a ticket, for per-challenge throttle buckets and burn marks. */
    public static function fingerprint(string $ticket): string
    {
        return hash('sha256', $ticket);
    }

    public static function isConsumed(string $ticket): bool
    {
        try {
            return cache()->has(self::burnKey($ticket));
        } catch (Throwable) {
            return false;
        }
    }

    /** Burn a ticket once it has been redeemed so it cannot mint a second token. */
    public static function consume(string $ticket, int $ttlSeconds): void
    {
        try {
            cache()->set(self::burnKey($ticket), 1, max(1, $ttlSeconds));
        } catch (Throwable $e) {
            // Cache outage: the ticket still dies at `exp` and the TOTP replay guard stays in force.
            logs()->warning('auth.api.challenge_burn_unavailable: ' . $e->getMessage());
        }
    }

    private static function burnKey(string $ticket): string
    {
        return 'auth.api.2fa_challenge_used.' . self::fingerprint($ticket);
    }
}
