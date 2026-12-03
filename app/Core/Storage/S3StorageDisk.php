<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use DateTimeImmutable;
use Flute\Core\Storage\Contracts\StorageDisk;
use Flute\Core\Support\ElapsedTime;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class S3StorageDisk implements StorageDisk
{
    public const SDK_CLASS = 'League\\Flysystem\\AwsS3V3\\AwsS3V3Adapter';

    private const CLIENT_CLASS = 'Aws\\S3\\S3Client';

    private const FILESYSTEM_CLASS = 'League\\Flysystem\\Filesystem';

    /** @param array<string, mixed> $config */
    public function __construct(
        private array $config,
        private ?LoggerInterface $logger = null,
        private ?object $filesystem = null,
    ) {
    }

    public static function sdkInstalled(): bool
    {
        return class_exists(self::SDK_CLASS);
    }

    public function put(string $path, string $contents): bool
    {
        return $this->attempt('put', $path, false, static function (mixed $fs) use ($path, $contents): bool {
            $fs->write($path, $contents);

            return true;
        });
    }

    public function get(string $path): ?string
    {
        return $this->attempt('get', $path, null, static fn(mixed $fs): ?string => $fs->fileExists($path)
            ? $fs->read($path)
            : null);
    }

    public function exists(string $path): bool
    {
        return $this->attempt('exists', $path, false, static fn(mixed $fs): bool => $fs->fileExists($path));
    }

    public function delete(string $path): bool
    {
        return $this->attempt('delete', $path, false, static function (mixed $fs) use ($path): bool {
            $fs->delete($path);

            return true;
        });
    }

    public function url(string $path): string
    {
        $root = trim((string) ( $this->config['root'] ?? '' ), '/');
        $path = ltrim($path, '/');
        $base = rtrim((string) ( $this->config['url'] ?? '' ), '/');
        if ($base !== '') {
            return $base . '/' . ( $root === '' ? '' : $root . '/' ) . $path;
        }

        if (self::sdkInstalled()) {
            try {
                $url = $this->attempt('url', $path, null, static fn(mixed $fs): string => $fs->publicUrl($path));
            } catch (RuntimeException) {
                $url = null;
            }
            if (is_string($url)) {
                return $url;
            }
        }

        return (
            rtrim((string) ( $this->config['endpoint'] ?? '' ), '/')
            . '/'
            . trim((string) ( $this->config['bucket'] ?? '' ), '/')
            . '/'
            . ( $root === '' ? '' : $root . '/' )
            . $path
        );
    }

    public function readStream(string $path)
    {
        return $this->attempt('readStream', $path, null, static fn(mixed $fs) => $fs->fileExists($path)
            ? $fs->readStream($path)
            : null);
    }

    public function writeStream(string $path, $resource): bool
    {
        return $this->attempt('writeStream', $path, false, static function (mixed $fs) use ($path, $resource): bool {
            $fs->writeStream($path, $resource);

            return true;
        });
    }

    public function size(string $path): ?int
    {
        return $this->attempt('size', $path, null, static fn(mixed $fs): ?int => $fs->fileExists($path)
            ? $fs->fileSize($path)
            : null);
    }

    public function lastModified(string $path): ?int
    {
        return $this->attempt('lastModified', $path, null, static fn(mixed $fs): ?int => $fs->fileExists($path)
            ? $fs->lastModified($path)
            : null);
    }

    public function files(string $dir): array
    {
        return $this->attempt('files', $dir, [], static function (mixed $fs) use ($dir): array {
            $files = [];
            foreach ($fs->listContents(trim($dir, '/'), false) as $item) {
                if ($item->isFile()) {
                    $files[] = [
                        'name' => basename($item->path()),
                        'size' => (int) $item->fileSize(),
                        'mtime' => (int) $item->lastModified(),
                    ];
                }
            }

            return $files;
        });
    }

    /**
     * Null on success, else the error code ('' = no answer), never the message: an AWS message can carry the key id.
     * A refusal to read or delete what the key could write comes back as `ReadDenied` / `DeleteDenied`.
     *
     * @param ?callable(string): bool $readable whether the object answers at its public URL
     */
    public function check(string $probe, ?callable $readable = null): ?string
    {
        try {
            $fs = $this->filesystem();
            $fs->write($probe, 'flute');
        } catch (Throwable $e) {
            return self::errorCode($e);
        }

        $failure = null;
        try {
            if ($fs->read($probe) !== 'flute') {
                $failure = 'ReadMismatch';
            } elseif ($readable !== null && !$readable($this->url($probe))) {
                $failure = 'NotPublic';
            }
        } catch (Throwable $e) {
            $failure = self::deniedAs($e, 'ReadDenied');
        }
        try {
            $fs->delete($probe);
        } catch (Throwable $e) {
            $failure ??= self::deniedAs($e, 'DeleteDenied');
        }

        return $failure;
    }

    private static function deniedAs(Throwable $e, string $code): string
    {
        $aws = self::errorCode($e);

        return $aws === 'AccessDenied' ? $code : $aws;
    }

    public function temporaryUrl(string $path, int $seconds, ?string $downloadName = null): ?string
    {
        $expires = ElapsedTime::shift(new DateTimeImmutable(), max(1, $seconds));
        $options = $downloadName === null
            ? []
            : ['get_object_options' => [
                'ResponseContentDisposition' => PrivateFiles::disposition($downloadName),
                'ResponseContentType' => 'application/octet-stream',
            ]];

        return $this->attempt('temporaryUrl', $path, null, static fn(mixed $fs): ?string => $fs->fileExists($path)
            ? $fs->temporaryUrl($path, $expires, $options)
            : null);
    }

    public function deleteDirectory(string $path): bool
    {
        if (trim($path, '/') === '') {
            return false;
        }

        return $this->attempt('deleteDirectory', $path, false, static function (mixed $fs) use ($path): bool {
            $fs->deleteDirectory($path);

            return true;
        });
    }

    /**
     * @template T
     * @template F
     * @param  callable(mixed): T $operation
     * @param  F                  $failed
     * @return T|F
     */
    private function attempt(string $name, string $path, mixed $failed, callable $operation): mixed
    {
        $fs = $this->filesystem();

        try {
            return $operation($fs);
        } catch (Throwable $e) {
            $this->logger?->warning('[storage] s3 ' . $name . ' failed', [
                'path' => $path,
                'error' => $e::class,
                'code' => self::errorCode($e),
            ]);

            return $failed;
        }
    }

    private static function errorCode(Throwable $e): string
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if (method_exists($cause, 'getAwsErrorCode') && is_string($cause->getAwsErrorCode())) {
                return $cause->getAwsErrorCode();
            }
        }

        return '';
    }

    private function filesystem(): mixed
    {
        if ($this->filesystem !== null) {
            return $this->filesystem;
        }

        if (!self::sdkInstalled()) {
            throw new RuntimeException(
                'The S3 disk needs the AWS SDK: run "composer require league/flysystem-aws-s3-v3", '
                . 'or switch filesystems.default back to "local".',
            );
        }

        $bucket = trim((string) ( $this->config['bucket'] ?? '' ));
        if ($bucket === '') {
            throw new RuntimeException('The S3 disk has no bucket set (filesystems.disks.s3.bucket).');
        }

        $client = self::make(self::CLIENT_CLASS, $this->clientOptions());
        $adapter = self::make(self::SDK_CLASS, $client, $bucket, trim((string) ( $this->config['root'] ?? '' ), '/'));

        return $this->filesystem = self::make(self::FILESYSTEM_CLASS, $adapter);
    }

    private static function make(string $class, mixed ...$arguments): object
    {
        return new $class(...$arguments);
    }

    /** @return array<string, mixed> */
    private function clientOptions(): array
    {
        $options = [
            'version' => 'latest',
            'region' => (string) ( $this->config['region'] ?? '' ) ?: 'us-east-1',
            'use_path_style_endpoint' => (bool) ( $this->config['use_path_style_endpoint'] ?? false ),
        ];

        $endpoint = trim((string) ( $this->config['endpoint'] ?? '' ));
        if ($endpoint !== '') {
            $options['endpoint'] = $endpoint;
        }

        $key = (string) ( $this->config['key'] ?? '' );
        $secret = (string) ( $this->config['secret'] ?? '' );
        if ($key !== '' && $secret !== '') {
            $options['credentials'] = ['key' => $key, 'secret' => $secret];
        }

        return $options;
    }
}
