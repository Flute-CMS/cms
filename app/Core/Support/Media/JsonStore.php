<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

/** A JSON file changed under a lock and swapped in whole, so a reader never meets a half-written one. */
final class JsonStore
{
    public function __construct(
        public readonly string $file,
    ) {
    }

    /** @return array<array-key, mixed> */
    public function read(): array
    {
        $data = is_file($this->file) ? json_decode((string) @file_get_contents($this->file), true) : null;

        return is_array($data) ? $data : [];
    }

    /**
     * @param callable(): array<array-key, mixed> $next builds the new content while the lock is held
     */
    public function write(callable $next): void
    {
        $dir = dirname($this->file);

        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new MediaException('media.errors.storage');
        }

        $lock = fopen($this->file . '.lock', 'c');

        if ($lock === false) {
            throw new MediaException('media.errors.storage');
        }

        try {
            flock($lock, LOCK_EX);
            $json = json_encode($next(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $tmp = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';

            if (file_put_contents($tmp, $json) === false || !rename($tmp, $this->file)) {
                @unlink($tmp);

                throw new MediaException('media.errors.storage');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
