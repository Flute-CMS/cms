<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Support;

use Hybridauth\Exception\InvalidAccessTokenException;
use OpenSSLAsymmetricKey;

/**
 * The two JWT operations OpenID sign-in needs, on OpenSSL alone: checking an RS256 id_token
 * against the provider's JWKS, and signing an ES256 client assertion.
 */
final class IdTokenJwt
{
    private const LEEWAY = 60;

    /**
     * @return array<string, mixed> the token's claims
     * @throws InvalidAccessTokenException
     */
    public static function verify(string $token, string $jwksJson, string $issuer, string $audience): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidAccessTokenException('Malformed id_token.');
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = json_decode(self::decode($headerB64), true);
        if (!is_array($header) || ( $header['alg'] ?? null ) !== 'RS256') {
            throw new InvalidAccessTokenException('Unsupported id_token algorithm.');
        }

        if (!is_string($header['kid'] ?? null) || $header['kid'] === '') {
            throw new InvalidAccessTokenException('id_token names no signing key.');
        }

        $key = self::jwksKey($jwksJson, $header['kid']);
        if (
            openssl_verify($headerB64 . '.' . $payloadB64, self::decode($signatureB64), $key, OPENSSL_ALGO_SHA256) !== 1
        ) {
            throw new InvalidAccessTokenException('id_token signature verification failed.');
        }

        $claims = json_decode(self::decode($payloadB64), true);
        if (!is_array($claims)) {
            throw new InvalidAccessTokenException('Unable to decode id_token payload.');
        }
        if (( $claims['iss'] ?? null ) !== $issuer) {
            throw new InvalidAccessTokenException('id_token issuer mismatch: expected ' . $issuer);
        }
        if (!in_array($audience, array_map('strval', (array) ( $claims['aud'] ?? [] )), true)) {
            throw new InvalidAccessTokenException('id_token audience mismatch: expected ' . $audience);
        }
        if (!isset($claims['exp']) || ( time() - self::LEEWAY ) >= (int) $claims['exp']) {
            throw new InvalidAccessTokenException('id_token has expired.');
        }
        if (isset($claims['iat']) && (int) $claims['iat'] > ( time() + self::LEEWAY )) {
            throw new InvalidAccessTokenException('id_token is issued in the future.');
        }

        return $claims;
    }

    /**
     * @param array<string, mixed> $claims
     * @throws InvalidAccessTokenException
     */
    public static function signEs256(array $claims, string $keyId, #[\SensitiveParameter] string $privateKeyPem): string
    {
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) {
            throw new InvalidAccessTokenException('The private key could not be read.');
        }

        $signed =
            self::encode((string) json_encode(['alg' => 'ES256', 'kid' => $keyId, 'typ' => 'JWT']))
            . '.'
            . self::encode((string) json_encode($claims));

        if (!openssl_sign($signed, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new InvalidAccessTokenException('The private key could not sign the client secret.');
        }

        return $signed . '.' . self::encode(self::derToRaw((string) $der));
    }

    public static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'));
    }

    /** OpenSSL returns an ECDSA signature as DER; JWS wants r and s as two 32-byte halves. */
    private static function derToRaw(string $der): string
    {
        $offset = 2 + ( ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0 );
        $raw = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\x00"), 32, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    /** @throws InvalidAccessTokenException */
    private static function jwksKey(string $jwksJson, string $kid): OpenSSLAsymmetricKey
    {
        $keys = json_decode($jwksJson, true)['keys'] ?? null;
        if (!is_array($keys) || $keys === []) {
            throw new InvalidAccessTokenException('Unable to fetch the provider JWKS keys.');
        }

        // A provider that rotates keys names the one it used: verifying with another would hide the mismatch.
        $jwk = null;
        foreach ($keys as $candidate) {
            if (is_array($candidate) && ( $candidate['kid'] ?? null ) === $kid) {
                $jwk = $candidate;
            }
        }
        if (!is_array($jwk) || ( $jwk['kty'] ?? null ) !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
            throw new InvalidAccessTokenException('No matching JWKS key for the id_token.');
        }

        $key = openssl_pkey_get_public(self::rsaPem(
            self::decode((string) $jwk['n']),
            self::decode((string) $jwk['e']),
        ));
        if ($key === false) {
            throw new InvalidAccessTokenException('Failed to parse RSA public key from JWKS.');
        }

        return $key;
    }

    private static function rsaPem(string $modulus, string $exponent): string
    {
        $der = static fn(string $tag, string $data): string => $tag . self::length(strlen($data)) . $data;
        $integer = static fn(string $bytes): string => $der("\x02", ord($bytes[0]) > 0x7F ? "\x00" . $bytes : $bytes);

        $rsaKey = $der("\x30", $integer(ltrim($modulus, "\x00")) . $integer($exponent));
        $algorithm = $der("\x30", $der("\x06", "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01") . "\x05\x00");
        $spki = $der("\x30", $algorithm . $der("\x03", "\x00" . $rsaKey));

        return (
            "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n"
        );
    }

    private static function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
