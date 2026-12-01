<?php

declare(strict_types = 1);

/*
 * The renames and copies of an engine update and their reversal, required by update-runner.php from the same
 * directory. Every operation decides from what is on disk, not from the journal alone: a step killed between two
 * renames is retried and finds each directory where it actually is.
 *
 * Update: the target is the staged release, its files come from the stage. Restore: the target is the manifest
 * of the version restored, its directories are the ones parked by the update that left it, its files the backup
 * that update took.
 */

if (!class_exists('FluteUpdateSwitch', false)) {
    require_once __DIR__ . '/update-runner.php';

    final class FluteUpdateSwitch
    {
        /** @var array{string, array}|null the manifest of megabytes every file of a step is looked up in */
        private static ?array $target = null;

        public const BACKUP = 'storage/app/update/backup';

        public const RELEASES = 'storage/app/update/releases';

        public const INSTALLED = 'storage/app/update/installed-release.json';

        /** Left in the backup for a path the site did not have: undoing deletes the file instead of restoring one. */
        public const ABSENT = '.flute-absent';

        public static function drain(string $base, array $j, float $deadline = 0.0): array
        {
            if (empty($j['drain_until'])) {
                $limit = (int) ini_get('max_execution_time') ?: 30;
                $j['drain_until'] = time() + max(5, min(30, $limit));
                self::signalWorkers($base);
            }

            if (time() < (int) $j['drain_until']) {
                $j['next'] = 'wait';
            }

            return $j;
        }

        public static function dirs(string $base, array $j, float $deadline = 0.0): array
        {
            return self::swapDirs($base, $j, 'dirs');
        }

        public static function data(string $base, array $j, float $deadline = 0.0): array
        {
            return self::swapDirs($base, $j, 'data');
        }

        public static function undoDirs(string $base, array $j, float $deadline = 0.0): array
        {
            return self::unswapDirs($base, $j, 'dirs');
        }

        public static function undoData(string $base, array $j, float $deadline = 0.0): array
        {
            return self::unswapDirs($base, $j, 'data');
        }

        public static function files(string $base, array $j, float $deadline = 0.0): array
        {
            $target = self::target($base, $j);
            $owned = $target['owned']['files'] ?? [];
            $previous = self::manifest($base . self::INSTALLED)['owned']['files'] ?? [];

            foreach ($owned as $path) {
                if (self::place($base, $j, $path) === 'new') {
                    $j['files_new'] = array_values(array_unique([...( $j['files_new'] ?? [] ), $path]));
                }
            }
            foreach (array_diff($previous, $owned) as $path) {
                self::remove($base, $j, $path);
            }

            return $j;
        }

        public static function undoFiles(string $base, array $j, float $deadline = 0.0): array
        {
            $target = self::target($base, $j);
            $previous = self::manifest($base . self::INSTALLED)['owned']['files'] ?? [];
            $seeds = $target['owned']['seed_if_absent'] ?? [];

            foreach (array_unique([...( $target['owned']['files'] ?? [] ), ...$previous, ...$seeds]) as $path) {
                self::putBack($base, $j, $path);
            }

            return $j;
        }

        public static function trees(string $base, array $j, float $deadline = 0.0): array
        {
            $paths = self::treePaths($base, $j);
            $removed = $paths['removed'];
            $list = [...$paths['placed'], ...$removed];
            $cursor = (int) ( $j['tree_cursor'] ?? 0 );

            for (; $cursor < count($list); $cursor++) {
                if ($deadline > 0.0 && microtime(true) >= $deadline) {
                    $j['tree_cursor'] = $cursor;
                    $j['next'] = 'more';

                    return $j;
                }

                $path = $list[$cursor];
                in_array($path, $removed, true) ? self::remove($base, $j, $path) : self::place($base, $j, $path);
            }

            $j['tree_cursor'] = $cursor;

            return $j;
        }

        public static function undoTrees(string $base, array $j, float $deadline = 0.0): array
        {
            $paths = self::treePaths($base, $j);
            $list = [...$paths['placed'], ...$paths['removed']];
            $cursor = (int) ( $j['undo_cursor'] ?? 0 );

            for (; $cursor < count($list); $cursor++) {
                if ($deadline > 0.0 && microtime(true) >= $deadline) {
                    $j['undo_cursor'] = $cursor;
                    $j['next'] = 'more';

                    return $j;
                }
                self::putBack($base, $j, $list[$cursor]);
            }

            $j['undo_cursor'] = $cursor;

            return $j;
        }

        public static function seed(string $base, array $j, float $deadline = 0.0): array
        {
            foreach (self::target($base, $j)['owned']['seed_if_absent'] ?? [] as $path) {
                if (!file_exists($base . $path)) {
                    self::place($base, $j, $path);
                    $j['files_new'] = array_values(array_unique([...( $j['files_new'] ?? [] ), $path]));
                }
            }

            return $j;
        }

        /**
         * Right after the last rename: with validate_timestamps=0 opcache serves the old code otherwise. Without a
         * reset the next app step waits until opcache revalidates by mtime.
         */
        public static function opcache(string $base, array $j, float $deadline = 0.0): array
        {
            if (!self::resetOpcache()) {
                $j['not_before'] = time() + (int) ini_get('opcache.revalidate_freq') + 1;
            }
            self::signalWorkers($base);

            return $j;
        }

        /** True when opcache_reset() ran; read from disable_functions first, calling it there can crash FPM. */
        public static function resetOpcache(): bool
        {
            $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
            if (!function_exists('opcache_reset') || in_array('opcache_reset', $disabled, true)) {
                return false;
            }

            return @opcache_reset() === true;
        }

        public static function parkedPath(string $base, string $path, string $version, string $id): string
        {
            $slash = strrpos($path, '/');
            $parent = $slash === false ? '' : substr($path, 0, $slash + 1);
            $name = $slash === false ? $path : substr($path, $slash + 1);

            return $base . $parent . '.' . $name . '.flute-' . $version . '-' . substr(str_replace('-', '', $id), 0, 8);
        }

        public static function manifest(string $file): array
        {
            $raw = @file_get_contents($file);
            $manifest = is_string($raw) ? json_decode($raw, true) : null;

            return is_array($manifest) ? $manifest : [];
        }

        private static function swapDirs(string $base, array $j, string $kind): array
        {
            foreach (self::target($base, $j)['owned'][$kind] ?? [] as $path) {
                $live = $base . $path;
                $parked = self::parkedPath($base, $path, (string) $j['from'], (string) $j['id']);
                $source = self::sourceDir($base, $j, $path);
                [$isLive, $isParked, $isSource] = [file_exists($live), file_exists($parked), file_exists($source)];

                if ($isLive && $isParked && !$isSource) {
                    $j['dirs'][$path] = 'swapped';

                    continue;
                }
                if ($isLive && $isParked) {
                    throw new RuntimeException('target_exists: ' . self::relative($base, $parked));
                }
                if (!$isSource) {
                    if (( $j['dirs'][$path] ?? null ) === 'new' && $isLive) {
                        continue;
                    }

                    throw new RuntimeException('stage_missing: ' . $path);
                }

                if ($isLive) {
                    self::rename($base, $live, $parked);
                    $j['dirs'][$path] = 'parked';
                    FluteUpdateRunner::write($base, $j);
                } elseif (!$isParked) {
                    $j['dirs'][$path] = 'new';
                    FluteUpdateRunner::write($base, $j);
                }

                self::rename($base, $source, $live);
                if (( $j['dirs'][$path] ?? null ) !== 'new') {
                    $j['dirs'][$path] = 'swapped';
                }
                FluteUpdateRunner::write($base, $j);
            }

            return $j;
        }

        private static function unswapDirs(string $base, array $j, string $kind): array
        {
            foreach (array_reverse(self::target($base, $j)['owned'][$kind] ?? []) as $path) {
                $live = $base . $path;
                $parked = self::parkedPath($base, $path, (string) $j['from'], (string) $j['id']);
                $source = self::sourceDir($base, $j, $path);
                [$isLive, $isParked, $isSource] = [file_exists($live), file_exists($parked), file_exists($source)];
                $isNew = ( $j['dirs'][$path] ?? null ) === 'new';

                if ($isParked) {
                    if ($isLive) {
                        self::rename($base, $live, $source);
                    }
                    self::rename($base, $parked, $live);
                } elseif ($isNew && $isLive && !$isSource) {
                    self::rename($base, $live, $source);
                }

                unset($j['dirs'][$path]);
                FluteUpdateRunner::write($base, $j);
            }

            return $j;
        }

        /** @return 'new'|'replaced'|'kept' */
        private static function place(string $base, array $j, string $path): string
        {
            $source = self::sourceFile($base, $j, $path);
            $live = $base . $path;
            if (!is_file($source)) {
                return 'kept';
            }

            $expected = self::target($base, $j)['files'][$path] ?? null;
            if (is_file($live) && is_string($expected) && hash_file('sha256', $live) === $expected) {
                return 'kept';
            }

            $state = self::backUp($base, $j, $path);
            if (!is_dir(dirname($live)) && !@mkdir(dirname($live), 0o775, true) && !is_dir(dirname($live))) {
                throw new RuntimeException('copy_failed: ' . $path);
            }

            $tmp = $live . '.flute-tmp';
            if (!@copy($source, $tmp)) {
                @unlink($tmp);

                throw new RuntimeException('copy_failed: ' . $path);
            }
            self::rename($base, $tmp, $live, replace: true);

            return $state;
        }

        private static function remove(string $base, array $j, string $path): void
        {
            if (is_file($base . $path)) {
                self::backUp($base, $j, $path);
                @unlink($base . $path);
            }
        }

        private static function putBack(string $base, array $j, string $path): void
        {
            $backup = self::backupPath($base, $j, $path);
            if (is_file($backup . self::ABSENT)) {
                @unlink($base . $path);
                @unlink($backup . self::ABSENT);

                return;
            }
            if (!is_file($backup)) {
                return;
            }

            $live = $base . $path;
            if (!is_dir(dirname($live))) {
                @mkdir(dirname($live), 0o775, true);
            }
            $tmp = $live . '.flute-tmp';
            if (!@copy($backup, $tmp)) {
                @unlink($tmp);

                throw new RuntimeException('copy_failed: ' . $path);
            }
            self::rename($base, $tmp, $live, replace: true);
        }

        /**
         * The first copy wins: a retry finds the live file already replaced and must not take it for the old one.
         *
         * @return 'new'|'replaced'
         */
        private static function backUp(string $base, array $j, string $path): string
        {
            $backup = self::backupPath($base, $j, $path);
            if (is_file($backup)) {
                return 'replaced';
            }
            if (is_file($backup . self::ABSENT)) {
                return 'new';
            }

            if (!is_dir(dirname($backup)) && !@mkdir(dirname($backup), 0o775, true) && !is_dir(dirname($backup))) {
                throw new RuntimeException('copy_failed: backup of ' . $path);
            }

            if (!is_file($base . $path)) {
                if (@file_put_contents($backup . self::ABSENT, '') === false) {
                    throw new RuntimeException('copy_failed: backup of ' . $path);
                }

                return 'new';
            }

            if (!@copy($base . $path, $backup . '.flute-tmp') || !@rename($backup . '.flute-tmp', $backup)) {
                @unlink($backup . '.flute-tmp');

                throw new RuntimeException('copy_failed: backup of ' . $path);
            }

            return 'replaced';
        }

        private static function rename(string $base, string $from, string $to, bool $replace = false): void
        {
            if (!$replace && file_exists($to)) {
                throw new RuntimeException('target_exists: ' . self::relative($base, $to));
            }
            if (!@rename($from, $to)) {
                $error = error_get_last();

                throw new RuntimeException(
                    'rename_failed: '
                    . self::relative($base, $from)
                    . ' -> '
                    . self::relative($base, $to)
                    . ( is_array($error) ? ' (' . $error['message'] . ')' : '' ),
                );
            }
        }

        /** @return array{placed: list<string>, removed: list<string>} */
        private static function treePaths(string $base, array $j): array
        {
            $target = self::target($base, $j);
            $previous = self::manifest($base . self::INSTALLED);
            $trees = $target['owned']['trees'] ?? [];

            $under = static function (array $manifest) use ($trees): array {
                $paths = [];
                foreach (array_keys($manifest['files'] ?? []) as $path) {
                    foreach ($trees as $tree) {
                        if (str_starts_with((string) $path, $tree . '/')) {
                            $paths[] = (string) $path;

                            break;
                        }
                    }
                }
                sort($paths, SORT_STRING);

                return $paths;
            };

            $placed = $under($target);

            return ['placed' => $placed, 'removed' => array_values(array_diff($under($previous), $placed))];
        }

        private static function target(string $base, array $j): array
        {
            $file = self::isRestore($j)
                ? $base . self::RELEASES . '/' . basename((string) $j['to']) . '.json'
                : $base . rtrim((string) ( $j['paths']['stage'] ?? '' ), '/') . '/flute-release.json';
            $key = $file . ':' . (int) @filemtime($file);
            if (self::$target === null || self::$target[0] !== $key) {
                self::$target = [$key, self::manifest($file)];
            }

            return self::$target[1];
        }

        private static function sourceDir(string $base, array $j, string $path): string
        {
            if (self::isRestore($j)) {
                return self::parkedPath($base, $path, (string) $j['to'], (string) $j['restore_id']);
            }

            return $base . rtrim((string) ( $j['paths']['stage'] ?? '' ), '/') . '/' . $path;
        }

        private static function sourceFile(string $base, array $j, string $path): string
        {
            return self::isRestore($j)
                ? $base . self::BACKUP . '/' . basename((string) $j['restore_id']) . '/' . $path
                : $base . rtrim((string) ( $j['paths']['stage'] ?? '' ), '/') . '/' . $path;
        }

        private static function backupPath(string $base, array $j, string $path): string
        {
            return $base . self::BACKUP . '/' . basename((string) $j['id']) . '/' . $path;
        }

        private static function isRestore(array $j): bool
        {
            return ( $j['mode'] ?? 'update' ) === 'restore';
        }

        private static function signalWorkers(string $base): void
        {
            @file_put_contents(FluteUpdateRunner::generationFile($base), (string) hrtime(true), LOCK_EX);
        }

        private static function relative(string $base, string $path): string
        {
            return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
        }
    }
}
