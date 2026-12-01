<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

final class IonCubePaths
{
    private const DIRECTIVE = 'ioncube.loader.encoded_paths';

    public static function currentRecommendation(string $root): ?string
    {
        return PackageRuntime::loaderLoaded() ? self::recommendation($root, (string) ini_get(self::DIRECTIVE)) : null;
    }

    public static function recommendation(string $root, string $configured): ?string
    {
        $root = self::normalize($root);
        $directories = self::encodedDirectories($root);
        if ($directories === [] && $configured === self::emptyScope($root)) {
            return null;
        }

        foreach ($directories ?: [$root] as $directory) {
            if (!self::covers($configured, $directory)) {
                return self::iniLine(implode(PATH_SEPARATOR, $directories ?: [$root]));
            }
        }

        return null;
    }

    public static function narrowDefault(string $root): void
    {
        $configured = ini_get(self::DIRECTIVE);
        if (!is_string($configured) || $configured === '' || !is_dir($root)) {
            return;
        }
        $root = self::normalize($root);
        if (self::normalize($configured) !== $root) {
            return;
        }

        $directories = array_map(
            static fn(string $name): string => $root . '/' . $name,
            array_map('strval', array_keys(self::markers($root))),
        );
        ini_set(self::DIRECTIVE, $directories === [] ? self::emptyScope($root) : implode(PATH_SEPARATOR, $directories));
    }

    public static function includeForInstall(string $directory): void
    {
        $configured = ini_get(self::DIRECTIVE);
        if ($configured !== false && $configured !== '' && self::isEncoded($directory)) {
            $directory = self::normalize($directory);
            if (!self::covers($configured, $directory)) {
                ini_set(self::DIRECTIVE, $configured . PATH_SEPARATOR . $directory);
            }
        }
    }

    public static function iniLine(string $value): string
    {
        return self::DIRECTIVE . ' = "' . addcslashes($value, '"$\\') . '"';
    }

    /** @return list<string> */
    public static function encodedDirectories(string $root): array
    {
        $directories = [];
        foreach (glob(rtrim($root, '/\\') . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (self::isEncoded($directory)) {
                $directories[] = self::normalize($directory);
            }
        }

        return $directories;
    }

    /**
     * The encoded packages of a directory with their markers, kept until the directory's mtime changes: asked several
     * times by every request, and each package costs two stats and a read.
     *
     * @return array<string, ?string> folder name => the marker's text, null for a package without one
     */
    public static function markers(string $root): array
    {
        static $known = [];

        clearstatcache(true, $root);
        $changed = (int) @filemtime($root);
        if (isset($known[$root]) && $known[$root][0] === $changed) {
            return $known[$root][1];
        }

        $file = \BASE_PATH . 'storage/app/cache/encoded-packages.json';
        $kept = json_decode((string) @file_get_contents($file), true);
        if (is_array($kept) && ( $kept[0] ?? null ) === [$root, $changed] && is_array($kept[1] ?? null)) {
            $known[$root] = [$changed, $kept[1]];

            return $kept[1];
        }

        $markers = [];
        foreach (self::encodedDirectories($root) as $directory) {
            $marker = @file_get_contents($directory . '/' . PackageRuntime::IONCUBE_MARKER);
            $markers[basename($directory)] = $marker === false ? null : $marker;
        }

        // A directory changed this very second may change again under the same mtime.
        if ($changed > 0 && $changed < ( time() - 2 )) {
            $known[$root] = [$changed, $markers];
            $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (
                @file_put_contents($temp, json_encode([[$root, $changed], $markers])) === false
                || !@rename($temp, $file)
            ) {
                @unlink($temp);
            }
        }

        return $markers;
    }

    public static function isEncoded(string $directory): bool
    {
        return is_file($directory . '/' . PackageRuntime::IONCUBE_MARKER) || is_file($directory . '/lic.txt');
    }

    private static function emptyScope(string $root): string
    {
        return $root . PATH_SEPARATOR . '-' . $root;
    }

    private static function covers(string $configured, string $directory): bool
    {
        $covered = false;
        foreach (explode(PATH_SEPARATOR, $configured) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $exclude = $entry[0] === '-';
            $path = self::normalize(ltrim($entry, '+-'));
            if ($path !== '' && self::isWithin($directory, $path)) {
                $covered = !$exclude;
            } elseif ($exclude && self::isWithin($path, $directory)) {
                $covered = false;
            }
        }

        return $covered;
    }

    private static function isWithin(string $path, string $parent): bool
    {
        return $path === $parent || str_starts_with($path, rtrim($parent, '/') . '/');
    }

    private static function normalize(string $path): string
    {
        if ($path === '') {
            return '';
        }
        $path = str_replace('\\', '/', realpath($path) ?: $path);

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
