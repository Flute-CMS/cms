<?php

declare(strict_types = 1);

namespace Flute\Core\Update;

final class MaintenanceWindow
{
    private string $basePath;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = rtrim(str_replace('\\', '/', $basePath ?? BASE_PATH), '/') . '/';
    }

    public static function liftLimits(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function during(callable $work): mixed
    {
        self::liftLimits();
        $opened = $this->open();

        try {
            return $work();
        } finally {
            $this->close($opened);
        }
    }

    /**
     * @return bool whether this call closed the site, and so must reopen it
     */
    public function open(): bool
    {
        [$storageFlag, $publicFlag] = $this->flags();

        if (is_file($storageFlag) || is_file($publicFlag)) {
            return false;
        }

        @mkdir(dirname($storageFlag), 0o775, true);
        @mkdir(dirname($publicFlag), 0o775, true);

        $payload = [
            'title' => 'Maintenance',
            'message' => 'Update in progress, please try again shortly.',
            'started_at' => date(DATE_ATOM),
            'pid' => getmypid(),
            'force' => false,
            'source' => 'flute-admin-update',
        ];

        @file_put_contents($storageFlag, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @file_put_contents($publicFlag, '1');

        // A fatal error (OOM, timeout) skips the finally that reopens the site.
        register_shutdown_function(static function () use ($storageFlag, $publicFlag): void {
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
                @unlink($storageFlag);
                @unlink($publicFlag);
            }
        });

        return true;
    }

    public function close(bool $openedHere): void
    {
        if (!$openedHere) {
            return;
        }

        [$storageFlag, $publicFlag] = $this->flags();

        $raw = is_file($storageFlag) ? @file_get_contents($storageFlag) : false;
        $payload = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        if (is_array($payload) && !empty($payload['force'])) {
            return;
        }

        @unlink($storageFlag);
        @unlink($publicFlag);
    }

    /**
     * @return array{string, string}
     */
    private function flags(): array
    {
        return [
            $this->basePath . 'storage/app/.maintenance-composer',
            $this->basePath . 'public/.maintenance-composer',
        ];
    }
}
