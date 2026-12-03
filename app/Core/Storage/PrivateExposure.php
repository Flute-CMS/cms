<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use Flute\Core\Resilience\OutboundHttp;
use Throwable;

final class PrivateExposure
{
    public const DISKS = [PrivateFiles::DISK, 'backups', PrivateFiles::REMOTE_DISK];

    /**
     * @param array<string, mixed> $config the filesystems config
     * @return list<string>
     */
    public static function shared(array $config): array
    {
        $disks = (array) ( $config['disks'] ?? [] );
        $bucket = trim((string) ( $disks['s3']['bucket'] ?? '' ));
        if ($bucket === '') {
            return [];
        }

        return array_values(array_filter(self::DISKS, static function (string $name) use ($disks, $bucket): bool {
            $disk = (array) ( $disks[$name] ?? StorageManager::BUILT_IN[$name] ?? [] );
            $own = trim((string) ( $disk['bucket'] ?? '' ));

            return ( $disk['driver'] ?? '' ) === 's3' && ( $own === '' || $own === $bucket );
        }));
    }

    /**
     * @param array<string, mixed>     $config the filesystems config
     * @param ?callable(string): bool $readable
     * @return list<string> the shared disks whose files anyone can read
     */
    public static function exposed(array $config, ?StorageManager $storage = null, ?callable $readable = null): array
    {
        $shared = self::shared($config);
        if ($shared === []) {
            return [];
        }
        $storage ??= new StorageManager($config, BASE_PATH);
        $readable ??= self::readable(...);
        $exposed = [];
        foreach ($shared as $name) {
            $disk = $storage->disk($name);
            $probe = 'flute-check-' . bin2hex(random_bytes(6)) . '.txt';
            if (!$disk->put($probe, 'flute')) {
                continue;
            }

            try {
                if ($readable($disk->url($probe))) {
                    $exposed[] = $name;
                }
            } finally {
                $disk->delete($probe);
            }
        }

        return $exposed;
    }

    public static function readable(string $url): bool
    {
        try {
            $response = OutboundHttp::client('storage', [
                'connect_timeout' => 3,
                'timeout' => 5,
                'http_errors' => false,
                'allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https']],
            ])->get($url);

            return $response->getStatusCode() === 200 && (string) $response->getBody() === 'flute';
        } catch (Throwable) {
            return false;
        }
    }

    public static function policy(string $bucket): string
    {
        return (string) json_encode([
            'Version' => '2012-10-17',
            'Statement' => [[
                'Effect' => 'Allow',
                'Principal' => '*',
                'Action' => ['s3:GetObject'],
                'Resource' => ['arn:aws:s3:::' . ( $bucket === '' ? 'bucket' : $bucket ) . '/assets/*'],
            ]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /** @param list<string> $disks */
    public static function folders(array $disks): string
    {
        return implode(', ', array_map(static fn(string $disk): string => $disk . '/', $disks));
    }
}
