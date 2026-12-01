<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use ZipArchive;

/** An engine archive is trusted only when its bytes, its sidecar signature and its inner manifest all agree. */
final class SignedRelease
{
    private const MANIFEST_MAX_BYTES = 16 * 1024 * 1024;

    public function __construct(
        private readonly ReleaseKeys $keys,
    ) {
    }

    /**
     * @param array<string, mixed> $sidecar `<archive>.sig.json`
     *
     * @throws ReleaseVerificationException
     */
    public function verify(string $archivePath, array $sidecar): ReleaseManifest
    {
        [$slug, $version, $channel, $sha256, $size, $manifestSha256, $keyId, $signature] = $this->sidecar($sidecar);

        if ($slug !== ReleaseSignature::CORE_SLUG) {
            throw new ReleaseVerificationException('slug', 'The archive is not an engine release.');
        }

        if (!is_file($archivePath) || !is_readable($archivePath)) {
            throw new ReleaseVerificationException('unreadable', 'The release archive cannot be read.');
        }

        if (filesize($archivePath) !== $size) {
            throw new ReleaseVerificationException('size', 'The release archive has the wrong size.');
        }

        if (!hash_equals($sha256, (string) hash_file('sha256', $archivePath))) {
            throw new ReleaseVerificationException('sha256', 'The release archive does not match its checksum.');
        }

        $publicKey = $this->keys->forSlug($keyId, $slug);
        if ($publicKey === null) {
            throw $this->keys->has($keyId)
                ? new ReleaseVerificationException('scope', 'The signing key may not sign the engine.')
                : new ReleaseVerificationException('unknown_key', 'The release is signed with an unknown key.');
        }

        $canonical = ReleaseSignature::canonical($slug, $version, $channel, $sha256, $size, $manifestSha256);
        if (!ReleaseSignature::verify($canonical, $signature, $publicKey)) {
            throw new ReleaseVerificationException('signature', 'The release signature is not valid.');
        }

        $manifest = $this->manifest($archivePath);

        if (!hash_equals($manifestSha256, $manifest->sha256())) {
            throw new ReleaseVerificationException('manifest_mismatch', 'The signature does not cover this manifest.');
        }

        if ($manifest->version !== $version || $manifest->channel !== $channel) {
            throw new ReleaseVerificationException('manifest_mismatch', 'The manifest is of another release.');
        }

        return $manifest;
    }

    /**
     * @param array<string, mixed> $sidecar
     *
     * @return array{string, string, string, string, int, string, string, string}
     */
    private function sidecar(array $sidecar): array
    {
        $strings = ['slug', 'version', 'channel', 'sha256', 'manifest_sha256', 'signing_key_id', 'signature'];
        foreach ($strings as $field) {
            if (!is_string($sidecar[$field] ?? null) || $sidecar[$field] === '') {
                throw new ReleaseVerificationException('sidecar', "The signature file has no {$field}.");
            }
        }

        if (( $sidecar['format'] ?? null ) !== 2 || !is_int($sidecar['size'] ?? null) || $sidecar['size'] < 1) {
            throw new ReleaseVerificationException('sidecar', 'The signature file has an unknown format.');
        }

        foreach (['sha256', 'manifest_sha256'] as $field) {
            if (!preg_match('/^[0-9a-f]{64}$/', $sidecar[$field])) {
                throw new ReleaseVerificationException('sidecar', "The signature file has a bad {$field}.");
            }
        }

        return [
            $sidecar['slug'],
            $sidecar['version'],
            $sidecar['channel'],
            $sidecar['sha256'],
            $sidecar['size'],
            $sidecar['manifest_sha256'],
            $sidecar['signing_key_id'],
            $sidecar['signature'],
        ];
    }

    private function manifest(string $archivePath): ReleaseManifest
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
            throw new ReleaseVerificationException('unreadable', 'The release archive is not a zip file.');
        }

        try {
            $stat = $zip->statName(ReleaseManifest::FILE);
            if ($stat === false) {
                throw new ReleaseVerificationException('manifest_missing', 'The release archive has no manifest.');
            }

            if ($stat['size'] > self::MANIFEST_MAX_BYTES) {
                throw new ReleaseVerificationException('manifest_invalid', 'The release manifest is too large.');
            }

            $json = $zip->getFromName(ReleaseManifest::FILE);
        } finally {
            $zip->close();
        }

        try {
            return ReleaseManifest::fromJson((string) $json);
        } catch (InvalidReleaseManifestException $e) {
            throw new ReleaseVerificationException('manifest_invalid', $e->getMessage(), $e);
        }
    }
}
