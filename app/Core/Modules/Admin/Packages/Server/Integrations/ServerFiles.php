<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations;

use Closure;
use Flute\Admin\Packages\Server\Services\PanelFileService;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Read-only file view for the auto-scan and detectors; errors read as "absent" and listings are memoized.
 */
final class ServerFiles
{
    /** @var array<string, list<array{name: string, is_file: bool}>> */
    private array $listed = [];

    /**
     * @param Closure(string): list<array{name: string, is_file: bool}> $list throws \RuntimeException when absent
     * @param Closure(string): string $read throws \RuntimeException when absent
     */
    public function __construct(
        private readonly Closure $list,
        private readonly Closure $read,
    ) {
    }

    public static function panel(PanelFileService $files, PanelConnection $connection, string $identifier): self
    {
        return new self(
            static fn(string $dir): array => $files->list($connection, $identifier, $dir),
            static fn(string $path): string => $files->contents($connection, $identifier, $path),
        );
    }

    /** @return list<array{name: string, is_file: bool}> */
    public function list(string $dir): array
    {
        if (!array_key_exists($dir, $this->listed)) {
            try {
                $this->listed[$dir] = array_values(( $this->list )($dir));
            } catch (\RuntimeException) {
                $this->listed[$dir] = [];
            }
        }

        return $this->listed[$dir];
    }

    /** @return list<string> sub-directory names, natural order */
    public function dirs(string $dir): array
    {
        return $this->names($dir, false, '');
    }

    /** @return list<string> file names ending in $extension, without it */
    public function files(string $dir, string $extension): array
    {
        return $this->names($dir, true, $extension);
    }

    public function read(string $path): ?string
    {
        try {
            $raw = ( $this->read )($path);
        } catch (\RuntimeException) {
            return null;
        }

        return trim($raw) !== '' ? $raw : null;
    }

    /** @return list<string> */
    private function names(string $dir, bool $isFile, string $extension): array
    {
        $names = [];
        foreach ($this->list($dir) as $item) {
            $name = (string) $item['name'];
            if ((bool) $item['is_file'] !== $isFile) {
                continue;
            }
            if ($extension !== '') {
                if (!str_ends_with(strtolower($name), strtolower($extension))) {
                    continue;
                }
                $name = substr($name, 0, -strlen($extension));
            }
            $names[] = $name;
        }

        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }
}
