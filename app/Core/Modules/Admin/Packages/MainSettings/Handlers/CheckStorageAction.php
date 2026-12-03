<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Storage\PrivateExposure;
use Flute\Core\Storage\S3StorageDisk;
use Flute\Core\Storage\StorageManager;

final class CheckStorageAction
{
    private const OUTCOMES = [
        'InvalidAccessKeyId' => 'bad_key',
        'SignatureDoesNotMatch' => 'bad_key',
        'AuthorizationHeaderMalformed' => 'bad_region',
        'PermanentRedirect' => 'bad_region',
        'NoSuchBucket' => 'no_bucket',
        'InvalidBucketName' => 'no_bucket',
        'AccessDenied' => 'denied',
        'ReadDenied' => 'denied_read',
        'DeleteDenied' => 'denied_delete',
        'NotPublic' => 'not_public',
        'ReadMismatch' => 'mismatch',
        '' => 'unreachable',
    ];

    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->replace(
            '#settings-storage-check',
            view('admin-main-settings::storage-check', [
                'result' => self::guarded(self::run(
                    (array) config('filesystems.disks.s3'),
                    (string) config('filesystems.default') === 's3',
                )),
            ])->render(),
        );
    }

    /**
     * @param array<string, mixed> $config
     * @return array{ok: bool, text: string}
     */
    public static function run(array $config, bool $public, ?S3StorageDisk $disk = null): array
    {
        if ($disk === null && !S3StorageDisk::sdkInstalled()) {
            return self::result('no_sdk');
        }
        if (trim((string) ( $config['bucket'] ?? '' )) === '' || trim((string) ( $config['key'] ?? '' )) === '') {
            return self::result('incomplete');
        }

        $code = ( $disk ?? new S3StorageDisk($config) )->check(
            'assets/flute-check-' . bin2hex(random_bytes(6)) . '.txt',
            $public ? PrivateExposure::readable(...) : null,
        );

        return $code === null
            ? self::result($public ? 'ok_public' : 'ok')
            : self::result(self::OUTCOMES[$code] ?? 'failed', $code);
    }

    /**
     * @param array{ok: bool, text: string} $result
     * @param ?array<string, mixed>          $config the filesystems config
     * @param ?callable(string): bool        $readable
     * @return array{ok: bool, text: string, snippet?: string}
     */
    public static function guarded(
        array $result,
        ?array $config = null,
        ?StorageManager $storage = null,
        ?callable $readable = null,
    ): array {
        $config ??= (array) config('filesystems');
        $exposed = $result['ok']
            ? PrivateExposure::exposed($config, $storage ?? app(StorageManager::class), $readable)
            : [];

        return $exposed === [] ? $result : self::exposedResult($config, $exposed);
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string>         $exposed
     * @return array{ok: bool, text: string, snippet: string}
     */
    public static function exposedResult(array $config, array $exposed): array
    {
        return [
            'ok' => false,
            'text' => (string) __('admin-main-settings.storage_check.private_public', [
                'folders' => PrivateExposure::folders($exposed),
            ]),
            'snippet' => PrivateExposure::policy((string) ( $config['disks']['s3']['bucket'] ?? '' )),
        ];
    }

    /** @return array{ok: bool, text: string} */
    private static function result(string $outcome, string $code = ''): array
    {
        return [
            'ok' => str_starts_with($outcome, 'ok'),
            'text' => (string) __(
                'admin-main-settings.storage_check.' . $outcome,
                $code === '' ? [] : ['code' => $code],
            ),
        ];
    }
}
