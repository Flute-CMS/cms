<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Security;

/**
 * Ed25519 detached-signature check, run after the SHA-256 checksum and before extraction.
 * A checksum from the same channel can be forged with the archive; only the marketplace key proves authenticity.
 *
 * FAIL-CLOSED: every malformed input (bad base64, wrong key length, unreadable
 * archive, wrong signature length) returns false. The method NEVER throws and
 * NEVER returns true on ambiguous input.
 */
final class PackageSignatureVerifier
{
    private const PUBLIC_KEY_BYTES = 32;

    private const SIGNATURE_BYTES = 64;

    public static function canonical(
        string $slug,
        string $version,
        string $channel,
        string $sha256hex,
        int $sizeBytes,
    ): string {
        return $slug . "\n" . $version . "\n" . $channel . "\n" . strtolower($sha256hex) . "\n" . $sizeBytes;
    }

    public function verifyCanonical(string $signatureBase64, string $canonical, string $publicKeyBase64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return false;
        }

        $signature = $this->decodeBase64($signatureBase64, self::SIGNATURE_BYTES);
        if ($signature === null) {
            return false;
        }

        $publicKey = $this->decodeBase64($publicKeyBase64, self::PUBLIC_KEY_BYTES);
        if ($publicKey === null) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, $canonical, $publicKey);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return non-empty-string|null
     */
    private function decodeBase64(string $value, int $expectedBytes): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // Strict: non-alphabet characters fail the decode instead of being dropped.
        $decoded = base64_decode($value, true);
        if ($decoded === false || $decoded === '' || strlen($decoded) !== $expectedBytes) {
            return null;
        }

        return $decoded;
    }
}
