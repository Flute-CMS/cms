<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Updaters;

use RuntimeException;

final class ConfigDefaultsMerger
{
    /** Read from env or holding non-literal values: rewriting them would bake one machine's values in. */
    private const UNTOUCHED = ['view', 'cache', 'logging', 'database'];

    /**
     * Adds only keys the package introduced since the previous one: a key the owner deleted stays deleted. Without the
     * previous package's config nothing is added to existing files.
     *
     * @return list<string> config names written
     */
    public function merge(string $packageDir, string $siteDir, ?string $previousDir = null): array
    {
        $written = [];

        foreach (glob($packageDir . '/*.php') ?: [] as $packageFile) {
            $name = basename($packageFile, '.php');
            $siteFile = $siteDir . '/' . $name . '.php';
            $previousFile = $previousDir === null ? null : $previousDir . '/' . $name . '.php';
            $shippedBefore = $previousFile !== null && is_file($previousFile);

            if (!is_file($siteFile)) {
                if (!$shippedBefore) {
                    $this->write($siteFile, (string) file_get_contents($packageFile));
                    $written[] = $name;
                }

                continue;
            }

            if ($previousFile === null || in_array($name, self::UNTOUCHED, true)) {
                continue;
            }

            $defaults = $this->literal($packageFile);
            $previous = $shippedBefore ? $this->literal($previousFile) : [];
            $current = $this->literal($siteFile);
            if ($defaults === null || $previous === null || $current === null) {
                continue;
            }

            $merged = $this->addMissing($current, $this->introduced($defaults, $previous));
            if ($merged === $current) {
                continue;
            }

            $this->write($siteFile, "<?php\n\nreturn " . var_export($merged, true) . ";\n");
            $written[] = $name;
        }

        return $written;
    }

    /**
     * @param array<array-key, mixed> $defaults
     * @param array<array-key, mixed> $previous
     * @return array<array-key, mixed>
     */
    private function introduced(array $defaults, array $previous): array
    {
        $introduced = [];
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $previous)) {
                $introduced[$key] = $value;
            } elseif (self::isMap($value) && self::isMap($previous[$key])) {
                $nested = $this->introduced($value, $previous[$key]);
                if ($nested !== []) {
                    $introduced[$key] = $nested;
                }
            }
        }

        return $introduced;
    }

    /**
     * @param array<array-key, mixed> $current
     * @param array<array-key, mixed> $introduced
     * @return array<array-key, mixed>
     */
    private function addMissing(array $current, array $introduced): array
    {
        foreach ($introduced as $key => $value) {
            if (!array_key_exists($key, $current)) {
                $current[$key] = $value;
            } elseif (self::isMap($value) && self::isMap($current[$key])) {
                $current[$key] = $this->addMissing($current[$key], $value);
            }
        }

        return $current;
    }

    /**
     * @phpstan-assert-if-true array<array-key, mixed> $value
     */
    private static function isMap(mixed $value): bool
    {
        return is_array($value) && $value !== [] && !array_is_list($value);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function literal(string $file): ?array
    {
        $source = (string) file_get_contents($file);
        if (str_contains($source, 'env(') || str_contains($source, 'getenv(')) {
            return null;
        }

        $data = ( static fn(string $path): mixed => require $path )($file);
        if (!is_array($data)) {
            return null;
        }

        $plain = true;
        array_walk_recursive($data, static function (mixed $value) use (&$plain): void {
            $plain = $plain && ( $value === null || is_scalar($value) );
        });

        return $plain ? $data : null;
    }

    private function write(string $file, string $content): void
    {
        // The rename takes the temp file's mode: keep what the owner set, and never leave a config world-writable.
        $perms = is_file($file) ? @fileperms($file) : false;
        $mode = $perms === false ? 0o644 : $perms & 0o777;
        $tmp = $file . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $content, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);

            throw new RuntimeException('Cannot write ' . $file . ': check the owner of the file and its folder.');
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            @chmod($file, $mode & ~0o002);
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}
