<?php

declare(strict_types = 1);

namespace Flute\Core\Composer;

/**
 * Class MaintenanceFlag
 *
 * Composer maintenance flag (private + public mirror) that gates the site during a composer run.
 */
class MaintenanceFlag
{
    private const MAINTENANCE_FLAG = 'storage/app/.maintenance-composer';

    private const MAINTENANCE_FLAG_PUBLIC = 'public/.maintenance-composer';

    /** @see enable() */
    private const MAINTENANCE_COMPOSER_MESSAGE = 'Update in progress, please try again shortly.';

    private const MAINTENANCE_SOURCE_COMPOSER = 'composer';

    public function __construct(
        private string $workingDir,
    ) {
    }

    public function path(): string
    {
        $base = rtrim(str_replace('\\', '/', $this->workingDir), '/');

        return $base . '/' . self::MAINTENANCE_FLAG;
    }

    public function publicPath(): string
    {
        $base = rtrim(str_replace('\\', '/', $this->workingDir), '/');

        return $base . '/' . self::MAINTENANCE_FLAG_PUBLIC;
    }

    public function exists(): bool
    {
        return is_file($this->path());
    }

    public function enable(): array
    {
        $path = $this->path();
        $publicPath = $this->publicPath();
        $dir = dirname($path);
        $publicDir = dirname($publicPath);

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        if (!is_dir($publicDir)) {
            @mkdir($publicDir, 0o775, true);
        }

        if (is_file($path)) {
            $existing = $this->readPayload($path);
            if ($this->shouldAdoptOrphanComposerMaintenance($existing)) {
                $existing['source'] = self::MAINTENANCE_SOURCE_COMPOSER;
                @file_put_contents($path, json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            @file_put_contents($publicPath, '1');

            return $existing;
        }

        $payload = [
            'title' => 'Maintenance',
            'message' => self::MAINTENANCE_COMPOSER_MESSAGE,
            'started_at' => date(DATE_ATOM),
            'pid' => getmypid(),
            'force' => false,
            'source' => self::MAINTENANCE_SOURCE_COMPOSER,
        ];

        @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @file_put_contents($publicPath, '1');

        return $payload;
    }

    public function disable(): void
    {
        $path = $this->path();
        if (is_file($path)) {
            $payload = $this->readPayload($path);
            if (!empty($payload['force'])) {
                return;
            }

            @unlink($path);
        }

        $publicPath = $this->publicPath();
        if (is_file($publicPath)) {
            @unlink($publicPath);
        }
    }

    public function readPayload(string $path): array
    {
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Clears maintenance only if this run owns the flag or left a composer orphan.
     * A flag created by another layer (e.g. the admin update screen) is never cleared here.
     */
    public function shouldClearAfterComposerRun(bool $hadMaintenanceFlag): bool
    {
        if (!$hadMaintenanceFlag) {
            return true;
        }

        $payload = $this->readPayload($this->path());
        if (!empty($payload['force'])) {
            return false;
        }

        if (( $payload['source'] ?? '' ) === self::MAINTENANCE_SOURCE_COMPOSER) {
            return true;
        }

        return false;
    }

    /**
     * A legacy flag (no source) whose creating process is gone is treated as crashed composer maintenance, so this
     * run clears it instead of locking the site forever. Live admin-update requests share the PID, so they are never adopted.
     */
    public function shouldAdoptOrphanComposerMaintenance(array $payload): bool
    {
        if (!empty($payload['force'])) {
            return false;
        }
        if (( $payload['source'] ?? '' ) !== '') {
            return false;
        }
        if (( $payload['message'] ?? '' ) !== self::MAINTENANCE_COMPOSER_MESSAGE) {
            return false;
        }
        $pid = (int) ( $payload['pid'] ?? 0 );
        if ($pid <= 0) {
            return true;
        }
        if (function_exists('posix_kill')) {
            return !@posix_kill($pid, 0);
        }

        return false;
    }

    public function markAsForced(array $payload, string $reason): void
    {
        $payload['force'] = true;
        $payload['force_reason'] = $reason;
        $payload['updated_at'] = date(DATE_ATOM);

        @file_put_contents($this->path(), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @file_put_contents($this->publicPath(), '1');
    }
}
