<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

/**
 * File-backed profile storage under storage/logs/profiler/: one serialised Profile per token plus a CSV index.
 * index.csv holds one line per profile (token,method,url,status,time,ip), so history search skips unserialising them.
 * Dev-only: failures degrade to false, null or empty, never an exception in the request.
 */
final class FileProfilerStorage
{
    private const DIR = 'logs/profiler';
    private const LIMIT = 100;
    private const TOKEN_RE = '/^[a-zA-Z0-9]{4,40}$/';

    public function write(Profile $profile): bool
    {
        try {
            $token = $profile->getToken();
            if (!preg_match(self::TOKEN_RE, $token)) {
                return false;
            }

            $dir = $this->dir();
            if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
                return false;
            }

            $ok = @file_put_contents($dir . '/' . $token . '.prof', serialize($profile->toArray()), LOCK_EX);
            if ($ok === false) {
                return false;
            }

            $line =
                implode(',', [
                    $token,
                    $profile->getMethod(),
                    str_replace(["\n", "\r", ','], ' ', $profile->getUrl()),
                    (string) $profile->getStatusCode(),
                    (string) $profile->getTime(),
                    str_replace(',', ' ', $profile->getIp()),
                ]) . "\n";

            @file_put_contents($dir . '/index.csv', $line, FILE_APPEND | LOCK_EX);
            $this->prune();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Full profile by token, or null when unknown/expired. */
    public function read(string $token): ?Profile
    {
        if (!preg_match(self::TOKEN_RE, $token)) {
            return null;
        }

        $file = $this->dir() . '/' . $token . '.prof';
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }

        $data = @unserialize($raw, ['allowed_classes' => false]);

        return is_array($data) ? Profile::fromArray($data) : null;
    }

    /**
     * Recent profiles, newest first, as summary rows for the history list.
     *
     * @return array<int,array{token:string,method:string,url:string,status:int,time:int,ip:string}>
     */
    public function find(int $limit = 50, string $query = ''): array
    {
        $index = $this->dir() . '/index.csv';
        if (!is_file($index)) {
            return [];
        }

        $lines = @file($index, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $query = trim($query);
        $out = [];

        foreach (array_reverse($lines) as $line) {
            $cols = explode(',', $line);
            if (count($cols) < 6) {
                continue;
            }

            $row = [
                'token' => $cols[0],
                'method' => $cols[1],
                'url' => $cols[2],
                'status' => (int) $cols[3],
                'time' => (int) $cols[4],
                'ip' => $cols[5],
            ];

            if ($query !== '' && stripos($row['url'] . ' ' . $row['method'] . ' ' . $row['status'], $query) === false) {
                continue;
            }

            $out[] = $row;
            if (count($out) >= max(1, $limit)) {
                break;
            }
        }

        return $out;
    }

    public function latestToken(): ?string
    {
        $rows = $this->find(1);

        return $rows[0]['token'] ?? null;
    }

    private function prune(): void
    {
        $files = glob($this->dir() . '/*.prof') ?: [];
        if (count($files) <= self::LIMIT) {
            return;
        }

        usort($files, static fn($a, $b) => @filemtime($a) <=> @filemtime($b));
        $excess = count($files) - self::LIMIT;
        for ($i = 0; $i < $excess; $i++) {
            @unlink($files[$i]);
        }

        $this->rewriteIndex();
    }

    private function rewriteIndex(): void
    {
        $index = $this->dir() . '/index.csv';
        $lines = @file($index, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        $kept = [];
        foreach ($lines as $line) {
            $token = explode(',', $line, 2)[0];
            if (preg_match(self::TOKEN_RE, $token) && is_file($this->dir() . '/' . $token . '.prof')) {
                $kept[] = $line;
            }
        }

        @file_put_contents($index, implode("\n", $kept) . "\n", LOCK_EX);
    }

    private function dir(): string
    {
        return function_exists('storage_path') ? storage_path(self::DIR) : sys_get_temp_dir() . '/flute-' . self::DIR;
    }
}
