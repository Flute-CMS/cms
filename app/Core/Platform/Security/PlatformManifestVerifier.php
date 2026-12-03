<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Security;

use Flute\Core\Platform\Exceptions\PackageVerificationException;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;

final class PlatformManifestVerifier
{
    public function __construct(
        private readonly ReleaseKeys $keys = new ReleaseKeys(),
    ) {
    }

    public function verify(string $archivePath, array $manifest, array $ticket): void
    {
        if ($archivePath === '' || !is_file($archivePath) || !is_readable($archivePath)) {
            throw new PackageVerificationException('artifact missing or unreadable');
        }

        $bytesSha = hash_file('sha256', $archivePath);
        if ($bytesSha === false) {
            throw new PackageVerificationException('unable to hash artifact');
        }

        $bytesSha = strtolower($bytesSha);
        $manifestSha = strtolower((string) ( $manifest['sha256'] ?? '' ));
        $ticketSha = strtolower((string) ( $ticket['sha256'] ?? '' ));

        if ($manifestSha === '' || !hash_equals($manifestSha, $bytesSha)) {
            throw new PackageVerificationException('sha256 mismatch against manifest');
        }

        if ($ticketSha === '' || !hash_equals($ticketSha, $bytesSha)) {
            throw new PackageVerificationException('sha256 mismatch against ticket');
        }

        $size = filesize($archivePath);
        if ($size === false) {
            throw new PackageVerificationException('unable to size artifact');
        }

        if ((int) $size !== (int) ( $manifest['artifact_size_bytes'] ?? -1 )) {
            throw new PackageVerificationException('size mismatch against manifest');
        }

        if ((int) $size !== (int) ( $ticket['size_bytes'] ?? -1 )) {
            throw new PackageVerificationException('size mismatch against ticket');
        }

        $manifestHash = strtolower((string) ( $manifest['manifest_sha256'] ?? '' ));
        if (!preg_match('/^[0-9a-f]{64}$/', $manifestHash)) {
            throw new PackageVerificationException('manifest hash missing');
        }

        $slug = (string) ( $manifest['slug'] ?? '' );
        $publicKey = $this->keys->forSlug((string) ( $manifest['signing_key_id'] ?? '' ), $slug);
        if ($publicKey === null) {
            throw new PackageVerificationException('unknown signing key');
        }

        $canonical = ReleaseSignature::canonical(
            $slug,
            (string) ( $manifest['version'] ?? '' ),
            (string) ( $manifest['channel'] ?? '' ),
            $bytesSha,
            (int) $size,
            $manifestHash,
        );

        if (!ReleaseSignature::verify($canonical, (string) ( $manifest['signature'] ?? '' ), $publicKey)) {
            throw new PackageVerificationException('signature verification failed');
        }
    }
}
