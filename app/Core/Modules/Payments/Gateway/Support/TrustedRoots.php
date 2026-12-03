<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway\Support;

use Composer\CaBundle\CaBundle;
use RuntimeException;

/**
 * The system roots plus the gateway's own, as one file to verify its API against: roots are added, never substituted.
 */
final class TrustedRoots
{
    /**
     * @return string|null the bundle path; null when the gateway's file holds no certificate
     * @throws RuntimeException when the bundle cannot be written
     */
    public static function bundle(string $pemFile, ?string $systemFile = null, ?string $directory = null): ?string
    {
        $extra = is_file($pemFile) ? (string) file_get_contents($pemFile) : '';
        if (!str_contains($extra, '-----BEGIN CERTIFICATE-----')) {
            return null;
        }

        $system = $systemFile ?? self::systemFile();
        $base = $system !== null && is_file($system) ? (string) file_get_contents($system) : '';
        $directory ??= storage_path('app/compiled');
        $path = rtrim($directory, '/') . '/ca-' . hash('sha256', $base . "\n" . $extra) . '.pem';

        if (!is_file($path)) {
            if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
                throw new RuntimeException('Cannot create the CA bundle directory ' . $directory);
            }
            // Written aside and moved in: a concurrent request never reads half a bundle.
            $tmp = $path . '.' . bin2hex(random_bytes(4));
            if (
                @file_put_contents($tmp, rtrim($base) . "\n" . $extra) === false
                || !rename($tmp, $path) && !is_file($path)
            ) {
                @unlink($tmp);

                throw new RuntimeException('Cannot write the CA bundle ' . $path);
            }
        }

        return $path;
    }

    private static function systemFile(): ?string
    {
        if (class_exists(CaBundle::class)) {
            return CaBundle::getSystemCaRootBundlePath();
        }

        $file = openssl_get_cert_locations()['default_cert_file'] ?? null;

        return is_string($file) && $file !== '' ? $file : null;
    }
}
