<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway\Support;

use Throwable;

/**
 * The signature schemes gateways actually use. Compare with {@see equals()} or
 * Notification::requireSignature() — never with == or ===.
 */
final class Sign
{
    /**
     * hash(implode($separator, $parts)), e.g. md5('shop:100:secret:order').
     *
     * @param array<array-key, null|scalar> $parts
     */
    public static function join(array $parts, string $separator = ':', string $algo = 'md5'): string
    {
        return hash($algo, implode($separator, array_map(static fn(mixed $part): string => (string) $part, $parts)));
    }

    public static function hmac(string $algo, string $data, string $key, bool $base64 = false): string
    {
        return $base64 ? base64_encode(hash_hmac($algo, $data, $key, true)) : hash_hmac($algo, $data, $key);
    }

    /**
     * Values of the scalar fields, ordered by key, glued together. Nested arrays and
     * nulls are skipped; booleans read 'true' / 'false', as gateways sign JSON.
     *
     * @param array<string, mixed> $fields
     * @param list<string> $exclude
     */
    public static function sortedValues(array $fields, array $exclude = []): string
    {
        return implode('', self::scalars($fields, $exclude));
    }

    /**
     * 'a=1&b=2' — pairs ordered by key (`a:1;b:2` with glue ';' and assign ':').
     *
     * @param array<string, mixed> $fields
     * @param list<string> $exclude
     */
    public static function sortedPairs(
        array $fields,
        string $glue = '&',
        array $exclude = [],
        string $assign = '=',
    ): string {
        $pairs = [];
        foreach (self::scalars($fields, $exclude) as $key => $value) {
            $pairs[] = $key . $assign . $value;
        }

        return implode($glue, $pairs);
    }

    /**
     * RSA or ECDSA, by the key.
     *
     * @param string $signature base64
     */
    public static function verify(
        string $data,
        string $signature,
        string $publicKeyPem,
        int $algo = OPENSSL_ALGO_SHA256,
    ): bool {
        $raw = base64_decode($signature, true);
        if ($raw === false || $raw === '') {
            return false;
        }

        try {
            $key = openssl_pkey_get_public($publicKeyPem);

            return $key !== false && openssl_verify($data, $raw, $key, $algo) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    /** Constant time. Two hex digests compare case-insensitively; an empty side never matches. */
    public static function equals(string $expected, ?string $actual): bool
    {
        $actual = trim((string) $actual);

        if (ctype_xdigit($expected) && ctype_xdigit($actual)) {
            $expected = strtolower($expected);
            $actual = strtolower($actual);
        }

        return $expected !== '' && $actual !== '' && hash_equals($expected, $actual);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $exclude
     *
     * @return array<string, string>
     */
    private static function scalars(array $fields, array $exclude): array
    {
        $scalars = [];
        foreach ($fields as $key => $value) {
            if (is_scalar($value) && !in_array((string) $key, $exclude, true)) {
                $scalars[(string) $key] = is_bool($value) ? ( $value ? 'true' : 'false' ) : (string) $value;
            }
        }
        ksort($scalars, SORT_STRING);

        return $scalars;
    }
}
