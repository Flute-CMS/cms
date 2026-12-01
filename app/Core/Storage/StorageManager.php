<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use Flute\Core\Storage\Contracts\StorageDisk;
use Psr\Log\LoggerInterface;

/**
 * Resolves named storage disks from config/filesystems.php.
 * The s3 disk is only built when the AWS/Flysystem SDK is installed; otherwise the manager warns and falls back to local (fail-closed).
 *
 * @phpstan-type DiskConfig array<string, mixed>
 */
final class StorageManager
{
    /** Disks that exist even when a site's saved config predates them. */
    public const BUILT_IN = [
        PrivateFiles::DISK => ['driver' => 'local', 'root' => 'storage/app/private', 'url' => ''],
        PrivateFiles::REMOTE_DISK => ['driver' => 's3'],
    ];

    /** Where a disk whose S3 cannot be used writes instead: its own folder, never the public one. */
    private const FALLBACK = [
        PrivateFiles::REMOTE_DISK => self::BUILT_IN[PrivateFiles::DISK],
    ];

    /**
     * @param array<string, mixed>       $config the full config/filesystems.php array
     * @param array<string, StorageDisk> $resolved
     */
    public function __construct(
        private array $config,
        private string $basePath,
        private ?LoggerInterface $logger = null,
        private array $resolved = [],
    ) {
    }

    private ?string $defaultName = null;

    public function getDefaultDiskName(): string
    {
        return $this->defaultName ??= $this->defaultDiskName();
    }

    private function defaultDiskName(): string
    {
        $default = (string) ( $this->config['default'] ?? 'local' );

        if ($default === 's3' && !S3StorageDisk::sdkInstalled()) {
            $this->warn(
                'filesystems.default is "s3" but the S3 SDK '
                . '(league/flysystem-aws-s3-v3) is not installed; falling back to local disk.',
            );

            return 'local';
        }

        if ($default === 's3' && trim((string) ( $this->config['disks']['s3']['bucket'] ?? '' )) === '') {
            $this->warn('filesystems.default is "s3" but no bucket is set; falling back to local disk.');

            return 'local';
        }

        return $default;
    }

    public function disk(?string $name = null): StorageDisk
    {
        $name ??= $this->getDefaultDiskName();

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        return $this->resolved[$name] = $this->resolve($name);
    }

    /** Whether the shared S3 bucket is set up, so a disk with the s3 driver really leaves the server. */
    public function hasRemote(): bool
    {
        return S3StorageDisk::sdkInstalled() && trim((string) ( $this->config['disks']['s3']['bucket'] ?? '' )) !== '';
    }

    public function default(): StorageDisk
    {
        return $this->disk($this->getDefaultDiskName());
    }

    private function resolve(string $name): StorageDisk
    {
        $disks = (array) ( $this->config['disks'] ?? [] );
        $diskConfig = (array) ( $disks[$name] ?? self::BUILT_IN[$name] ?? [] );
        $driver = (string) ( $diskConfig['driver'] ?? $name );

        if ($driver === 's3') {
            $local = self::FALLBACK[$name] ?? self::BUILT_IN[$name] ?? ( $name === 's3' ? [] : $diskConfig );
            // A disk without a bucket of its own (private, backups) shares the one of `s3`, in a folder named after it.
            if ($name !== 's3' && trim((string) ( $diskConfig['bucket'] ?? '' )) === '') {
                $diskConfig = ['root' => $name] + (array) ( $disks['s3'] ?? [] );
            }

            if (S3StorageDisk::sdkInstalled() && trim((string) ( $diskConfig['bucket'] ?? '' )) !== '') {
                return new S3StorageDisk($diskConfig, $this->logger);
            }

            $this->warn('Storage disk "' . $name . '" has no usable S3 (SDK or bucket missing); using the local disk.');

            // A disk with a root of its own falls back to it, never to the public one.
            return $this->localDisk($local);
        }

        return $this->localDisk($diskConfig);
    }

    /**
     * @param array<string, mixed> $diskConfig
     */
    private function localDisk(array $diskConfig = []): StorageDisk
    {
        $disks = (array) ( $this->config['disks'] ?? [] );
        $localConfig = $diskConfig !== [] ? $diskConfig : (array) ( $disks['local'] ?? [] );

        $root = (string) ( $localConfig['root'] ?? 'public' );
        if (!str_starts_with($root, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $root)) {
            $root = $this->basePath . $root;
        }
        $urlPrefix = (string) ( $localConfig['url'] ?? '' );

        return new LocalStorageDisk($root, $urlPrefix);
    }

    private function warn(string $message): void
    {
        if ($this->logger !== null) {
            $this->logger->warning('[storage] ' . $message);
        }
    }
}
