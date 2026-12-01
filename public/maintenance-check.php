<?php

declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$basePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

$storageFlag = $basePath . 'storage/app/.maintenance-composer';
$publicFlag = __DIR__ . DIRECTORY_SEPARATOR . '.maintenance-composer';
$vendorAutoload = $basePath . 'vendor/autoload.php';
$lockPath = $basePath . 'storage/composer/lock';

function flute_is_locked(string $lockPath): bool
{
    $handle = @fopen($lockPath, 'c+');
    if ($handle === false) {
        return false;
    }

    $locked = !@flock($handle, LOCK_EX | LOCK_NB);
    if (!$locked) {
        @flock($handle, LOCK_UN);
    }

    @fclose($handle);

    return $locked;
}

function flute_payload(string $storageFlag): array
{
    if (!is_file($storageFlag)) {
        return [];
    }

    $raw = @file_get_contents($storageFlag);
    if (!is_string($raw) || $raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    return is_array($decoded) ? $decoded : [];
}

function flute_age(array $payload, string $storageFlag, string $publicFlag): int
{
    if (!empty($payload['started_at']) && is_string($payload['started_at'])) {
        $ts = strtotime($payload['started_at']);
        if ($ts !== false) {
            return max(0, time() - $ts);
        }
    }

    $flagFile = is_file($storageFlag) ? $storageFlag : $publicFlag;
    $mtime = @filemtime($flagFile);
    if ($mtime !== false) {
        return max(0, time() - (int) $mtime);
    }

    return 0;
}

function flute_process_alive(int $pid): bool
{
    if (is_dir('/proc') && is_readable('/proc/1')) {
        return is_dir("/proc/{$pid}");
    }

    if (function_exists('posix_kill')) {
        $alive = @posix_kill($pid, 0);
        if (!$alive && posix_get_last_error() === 1) {
            return true;
        }

        return $alive;
    }

    return true;
}

function flute_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;

        // Symlinks first: composer puts them in vendor/bin, and is_dir() follows
        // them, so recursing would wipe the link target instead of the link.
        if (is_link($path)) {
            @unlink($path) || @rmdir($path);

            continue;
        }

        if (is_dir($path)) {
            flute_rrmdir($path);

            continue;
        }

        @unlink($path);
    }

    @rmdir($dir);
}

function flute_try_restore_vendor(string $basePath, array $payload): bool
{
    $vendorDir = $basePath . 'vendor';

    if (is_file($basePath . 'vendor/autoload.php')) {
        return true;
    }

    $backup = $payload['vendor_backup'] ?? null;
    if (!is_string($backup) || $backup === '') {
        return false;
    }

    $backupPath = $basePath . $backup;
    if (!is_dir($backupPath)) {
        return false;
    }

    if (is_dir($vendorDir)) {
        $failed = $basePath . 'vendor.__failed__' . date('Ymd-His');
        @rename($vendorDir, $failed);
        flute_rrmdir($failed);
    }

    return @rename($backupPath, $vendorDir);
}

// --- Main logic ---

function flute_clear_flags(string $storageFlag, string $publicFlag): never
{
    @unlink($storageFlag);
    @unlink($publicFlag);
    http_response_code(204);
    exit;
}

// An engine update holds the site through its journal, not the composer flags. A waiting page polls here, so the
// poll is an incoming request like any other: it gets 503 and drives a step, or the update stalls once the admin
// tab is gone. Same entry as public/index.php: the staged runner, never bootstrap/, which the update renames.
$journal = json_decode((string) @file_get_contents($basePath . 'storage/app/update/journal.json'), true);
$holding = ['switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck'];
if (is_array($journal) && ( $journal['format'] ?? null ) === 1 && in_array($journal['phase'] ?? null, $holding, true)) {
    $runner = $basePath . 'storage/app/update/' . basename((string) ( $journal['paths']['runner'] ?? '' )) . '/update-runner.php';
    if (!is_file($runner)) {
        header('Retry-After: 30');
        http_response_code(503);
        exit;
    }
    require_once $runner;
    if (FluteUpdateRunner::enterHttp($basePath)) {
        exit;
    }
}

$maintenance = is_file($storageFlag) || is_file($publicFlag);
if (!$maintenance) {
    http_response_code(204);
    exit;
}

$payload = flute_payload($storageFlag);
$age = flute_age($payload, $storageFlag, $publicFlag);

// With vendor/ in place the flag only stands while its holder still works: a live
// process, a held composer lock, or a forced flag after a failed vendor rollback.
if (is_file($vendorAutoload)) {
    $holderAlive = !empty($payload['pid']) && flute_process_alive((int) $payload['pid']);
    if (empty($payload['force']) && ( $age > 1800 || !$holderAlive && !flute_is_locked($lockPath) )) {
        flute_clear_flags($storageFlag, $publicFlag);
    }

    header('Retry-After: 10');
    http_response_code(503);
    exit;
}
$hardTimeout = 300; // 5 minutes

$isStale = $age >= $hardTimeout;

// PID liveness check (after 15s grace period)
if (!$isStale && $age >= 15 && !empty($payload['pid'])) {
    $pid = (int) $payload['pid'];
    if ($pid > 0 && !flute_process_alive($pid)) {
        $isStale = true;
    }
}

if ($isStale && !flute_is_locked($lockPath)) {
    // Both former branches ended in the same check — a successful restore only
    // matters because it makes autoload.php exist again.
    flute_try_restore_vendor($basePath, $payload);

    if (is_file($vendorAutoload)) {
        flute_clear_flags($storageFlag, $publicFlag);
    }
}

header('Retry-After: 30');
http_response_code(503);
exit;
