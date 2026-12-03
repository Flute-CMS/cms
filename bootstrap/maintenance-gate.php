<?php

declare(strict_types=1);

require_once __DIR__ . '/service-page.php';

if (!function_exists('flute_maintenance_gate')) {
    function flute_maintenance_gate(string $basePath): bool
    {
        $basePath = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR;

        $storageFlag = $basePath . 'storage/app/.maintenance-composer';
        $publicFlag = $basePath . 'public/.maintenance-composer';

        if (!is_file($storageFlag) && !is_file($publicFlag)) {
            return false;
        }

        $payload = flute_parse_maintenance_payload($storageFlag, $publicFlag);
        $age = flute_maintenance_age($payload, $storageFlag, $publicFlag);

        if (is_file($basePath . 'vendor/autoload.php')) {
            $holderAlive = !empty($payload['pid']) && flute_process_alive((int) $payload['pid']);
            $busy = $holderAlive || flute_is_composer_locked($basePath);

            if (empty($payload['force']) && ( !$busy || $age > 1800 )) {
                flute_clear_maintenance_flags($storageFlag, $publicFlag);

                return false;
            }
        } else {
            if ($age > 300) {
                flute_clear_maintenance_flags($storageFlag, $publicFlag);

                return false;
            }

            $isStale = flute_maintenance_is_stale($payload, $age, $basePath);

            if ($isStale && !flute_is_composer_locked($basePath)) {
                flute_try_restore_vendor($basePath, $payload);

                if (is_file($basePath . 'vendor/autoload.php')) {
                    flute_clear_maintenance_flags($storageFlag, $publicFlag);

                    return false;
                }
            }
        }

        $title = $payload['title'] ?? null;
        $message = $payload['message'] ?? null;

        if (!is_string($title) || $title === '') {
            $title = flute_service_text('maint_h1');
        }
        if (!is_string($message) || $message === '') {
            $message = flute_service_text('maint_lead');
        }

        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Retry-After: 10');
        header('Cache-Control: no-store');

        $safeTitle = flute_service_escape($title);
        $safeMessage = flute_service_escape($message);
        $state = flute_service_escape(flute_service_text('maint_state'));
        $done = json_encode(flute_service_text('maint_done'), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);

        echo flute_service_page($title, <<<HTML
            <h1>{$safeTitle}</h1>
            <p class="lead">{$safeMessage}</p>
            <div class="bar bar--wait"><i></i></div>
            <div class="status"><span id="state">{$state}</span><span id="timer">00:00</span></div>
            <script>
            (function () {
                var start = Date.now();
                var timer = document.getElementById('timer');
                function pad(n) { return n < 10 ? '0' + n : n; }
                setInterval(function () {
                    var s = Math.floor((Date.now() - start) / 1000);
                    timer.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60);
                }, 1000);

                function check() {
                    var x = new XMLHttpRequest();
                    x.open('GET', '/maintenance-check.php?_=' + Date.now(), true);
                    x.timeout = 5000;
                    x.onload = function () {
                        if (x.status === 204) {
                            document.getElementById('state').textContent = {$done};
                            location.reload();
                        }
                    };
                    x.send();
                }
                setInterval(check, 3000);
                setTimeout(check, 1000);
            })();
            </script>
            HTML);

        return true;
    }

    function flute_parse_maintenance_payload(string $storageFlag, string $publicFlag): array
    {
        foreach ([$storageFlag, $publicFlag] as $flag) {
            if (!is_file($flag)) {
                continue;
            }

            $raw = @file_get_contents($flag);
            if (!is_string($raw) || $raw === '') {
                continue;
            }

            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    function flute_clear_maintenance_flags(string $storageFlag, string $publicFlag): void
    {
        @unlink($storageFlag);
        @unlink($publicFlag);
    }

    function flute_maintenance_age(array $payload, string $storageFlag, string $publicFlag): int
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

    function flute_maintenance_is_stale(array $payload, int $ageSeconds, string $basePath): bool
    {
        if ($ageSeconds >= 300) {
            return true;
        }

        if ($ageSeconds < 15) {
            return false;
        }

        if (!empty($payload['pid'])) {
            $pid = (int) $payload['pid'];
            if ($pid > 0 && !flute_process_alive($pid)) {
                return true;
            }
        }

        return false;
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

    function flute_try_restore_vendor(string $basePath, array $payload): bool
    {
        $basePath = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR;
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
        }

        return @rename($backupPath, $vendorDir);
    }

    function flute_is_composer_locked(string $basePath): bool
    {
        $basePath = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR;

        $lockPath = $basePath . 'storage/composer/lock';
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
}
