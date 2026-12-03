<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Security;

use DateTimeImmutable;
use Flute\Core\Platform\Exceptions\PlatformException;
use Throwable;

/**
 * Checks a signed entitlements envelope `{kid, payload, sig}` (Ed25519 over the decoded payload bytes)
 * before anything of it is stored.
 */
final class EntitlementVerifier
{
    /**
     * @param array<string, string> $keys kid => base64 Ed25519 public key
     *
     * @throws PlatformException `entitlements.<reason>`, the envelope must not be stored
     *
     * @return array<string, mixed> the verified payload
     */
    public static function verify(mixed $envelope, array $keys, ?string $installationId, int $storedSeq): array
    {
        if (!is_array($envelope)) {
            throw self::reject('unsigned');
        }

        $kid = $envelope['kid'] ?? null;
        $payload = is_string($envelope['payload'] ?? null) ? base64_decode($envelope['payload'], true) : false;
        $sig = is_string($envelope['sig'] ?? null) ? base64_decode($envelope['sig'], true) : false;
        if (!is_string($kid) || $payload === false || $sig === false) {
            throw self::reject('unsigned');
        }

        $key = isset($keys[$kid]) ? base64_decode($keys[$kid], true) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw self::reject('unknown_key');
        }

        if (strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || !sodium_crypto_sign_verify_detached($sig, $payload, $key)) {
            throw self::reject('bad_signature');
        }

        $data = json_decode($payload, true);
        if (!is_array($data) || array_is_list($data)) {
            throw self::reject('malformed');
        }

        if ($installationId === null || ( $data['installation_id'] ?? null ) !== $installationId) {
            throw self::reject('wrong_installation');
        }

        if (!is_int($data['seq'] ?? null) || $data['seq'] < $storedSeq) {
            throw self::reject('rollback');
        }

        $expires = self::date($data['expires_at'] ?? null);
        $grace = self::date($data['grace_until'] ?? null) ?? $expires;
        if ($expires === null || $grace === null || $grace < $expires) {
            throw self::reject('malformed');
        }

        return $data;
    }

    /** @param array<array-key, mixed> $payload a verified payload */
    public static function state(array $payload, DateTimeImmutable $now): EntitlementState
    {
        $expires = self::date($payload['expires_at'] ?? null);
        if ($expires === null) {
            return EntitlementState::None;
        }

        return match (true) {
            $now <= $expires => EntitlementState::Active,
            $now <= ( self::date($payload['grace_until'] ?? null) ?? $expires ) => EntitlementState::Grace,
            default => EntitlementState::Expired,
        };
    }

    public static function date(mixed $value): ?DateTimeImmutable
    {
        try {
            return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function reject(string $reason): PlatformException
    {
        return new PlatformException('Entitlements rejected: ' . $reason, 'entitlements.' . $reason);
    }
}
