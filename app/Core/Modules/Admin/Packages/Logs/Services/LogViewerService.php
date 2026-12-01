<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Services;

use DirectoryIterator;
use Exception;
use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;
use Flute\Admin\Packages\Logs\Services\Concerns\ManagesLogCache;
use Flute\Admin\Packages\Logs\Services\Concerns\ParsesLogEntries;

class LogViewerService
{
    use ManagesLogCache;
    use ParsesLogEntries;

    private const TAIL_MAX_BYTES = 4 * 1024 * 1024;

    /**
     * Sanitize log file name to prevent path traversal.
     *
     * @throws Exception
     */
    protected function sanitizeLogFileName(string $logFile): string
    {
        // path() turns backslashes into separators, so `..\..\x.log` must lose them here too.
        $logFile = basename(str_replace('\\', '/', $logFile));

        if ($logFile === '' || $logFile === '.' || $logFile === '..') {
            throw new Exception('Invalid log file name.');
        }

        if (!str_ends_with($logFile, '.log')) {
            throw new Exception('Invalid log file extension.');
        }

        return $logFile;
    }

    public function getLogContent(string $logFile, int $lines = 500): array
    {
        $logFile = $this->sanitizeLogFileName($logFile);
        $cacheKey = $this->getCacheKey($logFile, $lines);

        if ($this->isCacheValid($cacheKey)) {
            return $this->logCache[$cacheKey]['data'];
        }

        $logPath = path('storage/logs/' . $logFile);

        if (!file_exists($logPath)) {
            return [];
        }

        $content = $this->readLastLines($logPath, $lines);
        $parsedEntries = $this->parseLogContent($content);

        usort($parsedEntries, static fn($a, $b) => strtotime($b['datetime']) <=> strtotime($a['datetime']));

        $this->cacheLogData($cacheKey, $parsedEntries);

        return $parsedEntries;
    }

    public function extractFileInfo(string $message): array
    {
        $filePath = '';
        $lineNumber = 0;

        $patterns = [
            '/in\s+(.+\.php)\s+on\s+line\s+(\d+)/',
            '/(.+\.php):(\d+)/',
            '/(.+\.php)\((\d+)\)/',
            '/Stack trace:\s*#0\s+(.+\.php)\((\d+)\)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $matches)) {
                $filePath = $matches[1];
                $lineNumber = (int) $matches[2];

                break;
            }
        }

        return [
            'file_path' => $filePath,
            'line_number' => $lineNumber,
            'file_name' => $filePath ? basename($filePath) : '',
            'relative_path' => $filePath ? $this->getRelativePath($filePath) : '',
        ];
    }

    public function clearLog(string $logger): bool
    {
        $logger = $this->sanitizeLogFileName($logger);
        $logPath = path('storage/logs/' . $logger);
        if (!file_exists($logPath)) {
            return false;
        }

        $this->clearLogCache($logger);

        return file_put_contents($logPath, '') !== false;
    }

    public function getLogFiles(): array
    {
        $result = [];
        $logsPath = path('storage/logs');

        if (!is_dir($logsPath)) {
            return $result;
        }

        $fs = new DirectoryIterator($logsPath);

        foreach ($fs as $file) {
            if ($file->isFile() && $file->getExtension() === 'log') {
                $size = $file->getSize();
                $modified = $file->getMTime();
                $fileName = $file->getFilename();

                $result[$fileName] = [
                    'name' => $fileName,
                    'path' => $file->getPathname(),
                    'size' => AboutSystemHelper::formatBytes($size),
                    'size_bytes' => $size,
                    'modified' => date(default_date_format(), $modified),
                    'modified_timestamp' => $modified,
                    'is_active' => $this->isActiveLogFile($fileName),
                ];
            }
        }

        uasort($result, static fn($a, $b) => $b['modified_timestamp'] <=> $a['modified_timestamp']);

        return $result;
    }

    protected function readLastLines(string $filePath, int $lines): string
    {
        if (!file_exists($filePath)) {
            return '';
        }

        $fileSize = filesize($filePath);

        if (!$fileSize) {
            return '';
        }

        if ($fileSize < 65536) {
            return file_get_contents($filePath) ?: '';
        }

        $handle = fopen($filePath, 'r');

        if ($handle === false) {
            return '';
        }

        $chunkSize = 8192;
        $chunks = [];
        $read = 0;
        $lineCount = 0;
        $offset = $fileSize;

        // Bounded: a file with few newlines must not be pulled into memory whole.
        while ($offset > 0 && $lineCount <= $lines && $read < self::TAIL_MAX_BYTES) {
            $readSize = min($chunkSize, $offset);
            $offset -= $readSize;
            fseek($handle, $offset);
            $chunk = fread($handle, $readSize);
            if ($chunk === false) {
                break;
            }
            $chunks[] = $chunk;
            $read += $readSize;
            $lineCount += substr_count($chunk, "\n");
        }

        fclose($handle);
        $buffer = implode('', array_reverse($chunks));

        if ($lineCount > $lines) {
            $pos = 0;
            $skip = $lineCount - $lines;

            for ($i = 0; $i < $skip; $i++) {
                $next = strpos($buffer, "\n", $pos);

                if ($next === false) {
                    break;
                }

                $pos = $next + 1;
            }

            $buffer = substr($buffer, $pos);
        }

        return $buffer;
    }

    protected function getRelativePath(string $filePath): string
    {
        $basePath = $this->basePath();
        $realPath = realpath($filePath);

        if ($basePath && $realPath && $this->pathIsInsideBase($realPath, $basePath)) {
            return ltrim(substr($realPath, strlen($basePath)), '/\\');
        }

        return $filePath;
    }

    protected function isActiveLogFile(string $fileName): bool
    {
        $fileName = $this->sanitizeLogFileName($fileName);
        $logPath = path('storage/logs/' . $fileName);
        if (!file_exists($logPath)) {
            return false;
        }

        $lastModified = filemtime($logPath) ?: 0;

        return ( time() - $lastModified ) < 3600;
    }

    protected function basePath(): ?string
    {
        $basePath = defined('BASE_PATH') ? realpath(BASE_PATH) : realpath(dirname(__DIR__, 8));

        return $basePath === false ? null : rtrim($this->normalizePath($basePath), '/') . '/';
    }

    private function pathIsInsideBase(string $path, string $basePath): bool
    {
        $path = $this->normalizePath($path);
        $basePath = rtrim($this->normalizePath($basePath), '/') . '/';

        return $path === rtrim($basePath, '/') || str_starts_with($path, $basePath);
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
