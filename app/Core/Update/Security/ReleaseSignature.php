<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Security;

use Flute\Core\ModulesManager\Security\PackageSignatureVerifier;

/** Format-2 release signature: ed25519 over a canonical string that binds the archive to its manifest. */
final class ReleaseSignature
{
    public const CORE_SLUG = 'flute-core';

    public static function canonical(
        string $slug,
        string $version,
        string $channel,
        string $archiveSha256,
        int $size,
        string $manifestSha256,
    ): string {
        return implode("\n", [
            'flute-sig-v2',
            $slug,
            $version,
            $channel,
            strtolower($archiveSha256),
            (string) $size,
            strtolower($manifestSha256),
        ]);
    }

    public static function sign(string $canonical, #[\SensitiveParameter] string $secretKeyBase64): string
    {
        $secret = base64_decode($secretKeyBase64, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \InvalidArgumentException('The signing key is not a base64 ed25519 secret key.');
        }

        return base64_encode(sodium_crypto_sign_detached($canonical, $secret));
    }

    public static function verify(string $canonical, string $signatureBase64, string $publicKeyBase64): bool
    {
        return ( new PackageSignatureVerifier() )->verifyCanonical($signatureBase64, $canonical, $publicKeyBase64);
    }
}
