<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

/**
 * Exclusive file lock guarding against concurrent admin-triggered updates.
 *
 * Non-blocking LOCK_EX on storage/app/temp/updates.
 */
class UpdateLock
{
    /**
     * @var resource|null
     */
    protected $handle = null;

    public function acquire(): bool
    {
        if ($this->handle !== null) {
            return true;
        }

        $lockDir = storage_path('app/temp/updates');
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0o755, true) && !is_dir($lockDir)) {
            return false;
        }

        $handle = @fopen($lockDir . '/.admin-update.lock', 'cb');
        if ($handle === false) {
            return false;
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->handle = $handle;

        return true;
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
