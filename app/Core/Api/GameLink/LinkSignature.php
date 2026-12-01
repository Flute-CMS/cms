<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Flute\Core\Resilience\Locks;

/**
 * Request signing. The HMAC key is the lowercase hex sha256 of the server token (the stored hash), so the site
 * verifies without the plaintext and the token itself never travels.
 */
final class LinkSignature
{
    public const HEADER_TIMESTAMP = 'X-Flute-Timestamp';
    public const HEADER_SIGNATURE = 'X-Flute-Signature';

    /** Names the server: the token is never sent. */
    public const HEADER_KEY = 'X-Flute-Key';

    /** Fresh per request; signed with it and binds the signed answer to it. */
    public const HEADER_NONCE = 'X-Flute-Nonce';

    public const NONCE_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

    public const SKEW_MS = 60_000;

    private const REPLAY_TTL = 130;

    public static function keyFromToken(#[\SensitiveParameter] string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /** A one-way name of the key: whoever reads it on the wire learns neither K nor the token. */
    public static function keyId(string $keyHex): string
    {
        return substr(hash('sha256', $keyHex), 0, 32);
    }

    public static function sign(
        string $keyHex,
        string $timestamp,
        string $method,
        string $path,
        string $body,
        string $nonce,
    ): string {
        // The nonce is signed so nobody on the way can swap the nonces of two requests and so their answers.
        $message =
            $timestamp . "\n" . strtoupper($method) . "\n" . $path . "\n" . hash('sha256', $body) . "\n" . $nonce;

        return 'sha256=' . hash_hmac('sha256', $message, $keyHex);
    }

    /** The nonce binds the answer to its request, so a recorded answer cannot be played back. */
    public static function signResponse(string $keyHex, string $nonce, int $status, string $body): string
    {
        $message = "response\n" . $nonce . "\n" . $status . "\n" . hash('sha256', $body);

        return 'sha256=' . hash_hmac('sha256', $message, $keyHex);
    }

    public static function verify(
        string $keyHex,
        string $timestamp,
        string $signature,
        string $method,
        string $path,
        string $body,
        string $nonce,
        ?int $nowMs = null,
    ): bool {
        if (
            $keyHex === ''
            || !ctype_digit($timestamp)
            || $signature === ''
            || preg_match(self::NONCE_PATTERN, $nonce) !== 1
        ) {
            return false;
        }

        $nowMs ??= (int) floor(microtime(true) * 1000);
        if (abs($nowMs - (int) $timestamp) > self::SKEW_MS) {
            return false;
        }

        return hash_equals(self::sign($keyHex, $timestamp, $method, $path, $body, $nonce), self::normalize($signature));
    }

    /** The one form both verify() and consume() see: trimmed, lower-case. */
    public static function normalize(string $signature): string
    {
        return strtolower(trim($signature));
    }

    /**
     * First sight of a signature inside the skew window, on any host when the
     * cache is shared (see {@see Locks}). Fails closed when the lock storage is
     * unavailable: a replay window is worse than a refused request.
     */
    public static function consume(string $signature): bool
    {
        // Never released: the lock living out the replay window is the memory of the signature.
        return Locks::acquire('link.sig.' . hash('sha256', self::normalize($signature)), self::REPLAY_TTL) !== null;
    }
}
