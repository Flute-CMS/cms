<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Exception;
use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Scheduler\TaskScheduler;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\IntrospectionProcessor;
use Monolog\Processor\WebProcessor;
use Throwable;

class LoggerService
{
    /** Fallback retention when config('logging.retention_days') is unreadable. */
    protected const MAX_FILES = 31;

    protected const MIN_RETENTION_DAYS = 1;

    /** Fallback per-file ceiling in MB when the config is unreadable. */
    protected const MAX_FILE_SIZE_MB = 64;

    protected const CACHE_KEY = 'logger_maintenance';

    protected const CACHE_TTL = 86400;

    protected const DEFAULT_DYNAMIC_LEVEL = Level::Info->value;

    protected array $loggers = [];

    public function __construct(array $loggersConfig, bool $debug = false)
    {
        $loggersConfig['cron'] = [
            'path' => BASE_PATH . '/storage/logs/cron.log',
            'level' => Level::Info->value,
        ];

        // Both channels write a debug line for nearly every request and cron tick: only debug mode keeps them.
        foreach (['flute', 'cron'] as $chatty) {
            if (isset($loggersConfig[$chatty])) {
                $loggersConfig[$chatty]['level'] = $debug
                    ? Level::Debug->value
                    : max(Level::Info->value, (int) $loggersConfig[$chatty]['level']);
            }
        }

        foreach ($loggersConfig as $name => $config) {
            $this->addLogger($name, $config['path'], $config['level']);
        }
    }

    public function addLogger(string $name, string $logFile, int $logLevel = Level::Debug->value): void
    {
        $level = Level::tryFrom($logLevel) ?? Level::Debug;
        $logger = new Logger($name);

        $logger->pushProcessor(new IntrospectionProcessor());
        $logger->pushProcessor(new WebProcessor());
        $logger->pushProcessor(self::crashReportProcessor());
        $logger->pushProcessor(RequestIdMiddleware::logProcessor());

        try {
            $handler = new RotatingFileHandler($logFile, self::retentionDays(), $level, true, 0o660, true);

            $lineFormatter = new LineFormatter(
                "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
                'Y-m-d H:i:s',
            );
            $handler->setFormatter($lineFormatter);

            $logger->pushHandler(new WhatFailureGroupHandler([$handler]));
        } catch (Throwable) {
            $logger->pushHandler(new NullHandler($level));
        }

        $this->loggers[$name] = $logger;
    }

    /**
     * @throws Exception
     */
    public function getLogger(string $name): Logger
    {
        $name = $this->normalizeLoggerName($name);

        if (!isset($this->loggers[$name])) {
            $this->createDynamicLogger($name);
        }

        return $this->loggers[$name];
    }

    public function getLoggersNames(): array
    {
        return array_keys($this->loggers);
    }

    /**
     * Delete log files older than the retention window and return how many
     * bytes that freed.
     *
     * Monolog's own MAX_FILES pruning only runs while a handler ROTATES, i.e.
     * on the first write of a new day, and only for the logs that process
     * happens to touch — dynamic channels and stale files (caddy dumps,
     * yesterday's crash) were never collected.
     *
     * Files inside the window are kept, but a single one may still run away
     * within one day (a boot-time error logged per module reached ~950MB), so
     * anything over the size ceiling is trimmed to its most recent half —
     * newest lines are the ones worth keeping.
     */
    public function cleanupOldLogs(): int
    {
        $cutoff = strtotime('today') - ( ( self::retentionDays() - 1 ) * 86400 );
        $ceiling = self::maxFileSize();
        $freed = 0;

        foreach (glob(BASE_PATH . '/storage/logs/*.{log,log.gz}', GLOB_BRACE) ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }

            $modified = @filemtime($file);

            if ($modified === false) {
                continue;
            }

            if ($modified < $cutoff) {
                $size = (int) @filesize($file);

                if (@unlink($file)) {
                    $freed += $size;
                }

                continue;
            }

            $freed += $this->trimOversized($file, $ceiling);
        }

        return $freed;
    }

    /**
     * Cut a runaway log down to its newest half, in place.
     *
     * In place matters: Monolog holds an open handle on the active file, so
     * rename-and-replace would leave it writing to a detached inode (and fails
     * outright on Windows). Copies the tail through a temp file in 1MB chunks
     * rather than reading megabytes into memory.
     *
     * @return int Bytes freed (0 when the file is within the ceiling).
     */
    protected function trimOversized(string $file, int $ceiling): int
    {
        if ($ceiling <= 0 || (int) @filesize($file) <= $ceiling || str_ends_with($file, '.gz')) {
            return 0;
        }

        $target = @fopen($file, 'r+b');
        if ($target === false) {
            return 0;
        }

        // Writers lock each record (useLocking), so a line appended while the tail is copied is kept, not cut off.
        if (!flock($target, LOCK_EX)) {
            fclose($target);

            return 0;
        }

        try {
            $size = (int) ( fstat($target)['size'] ?? 0 );
            if ($size <= $ceiling) {
                return 0;
            }

            $temp = @tmpfile();
            if ($temp === false) {
                return 0;
            }

            // Start one line late so the survivor never opens mid-record.
            fseek($target, $size - intdiv($ceiling, 2));
            fgets($target);
            stream_copy_to_stream($target, $temp);

            $marker = sprintf(
                "[%s] logs.INFO: --- trimmed by logs:cleanup, %s of older entries dropped ---\n",
                date('Y-m-d H:i:s'),
                self::formatBytes($size - (int) ftell($temp)),
            );

            rewind($temp);
            ftruncate($target, 0);
            rewind($target);
            fwrite($target, $marker);
            stream_copy_to_stream($temp, $target);
            fflush($target);
            fclose($temp);
        } finally {
            flock($target, LOCK_UN);
            fclose($target);
        }

        clearstatcache(true, $file);

        return max(0, $size - (int) @filesize($file));
    }

    /**
     * Retention window in days from config('logging.retention_days').
     *
     * Read defensively: loggers are built during bootstrap, where config() may
     * not exist yet — and a logger that throws would take the whole boot with
     * it. Values below one day are raised to one so a typo can never wipe the
     * logs written a minute ago.
     */
    public static function retentionDays(): int
    {
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        if (!function_exists('config')) {
            return self::MAX_FILES;
        }

        try {
            $days = (int) ( config('logging.retention_days') ?? self::MAX_FILES );
        } catch (Throwable) {
            return self::MAX_FILES;
        }

        return $cached = max(self::MIN_RETENTION_DAYS, $days);
    }

    /**
     * Per-file ceiling in bytes from config('logging.max_file_size_mb').
     * Zero or less disables trimming entirely.
     */
    public static function maxFileSize(): int
    {
        if (!function_exists('config')) {
            return self::MAX_FILE_SIZE_MB * 1048576;
        }

        try {
            $mb = (int) ( config('logging.max_file_size_mb') ?? self::MAX_FILE_SIZE_MB );
        } catch (Throwable) {
            return self::MAX_FILE_SIZE_MB * 1048576;
        }

        return $mb > 0 ? $mb * 1048576 : 0;
    }

    public static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        return round($bytes / ( 1024 ** $power ), $power > 1 ? 1 : 0) . ' ' . $units[$power];
    }

    public function setupCron(): void
    {
        if (config('app.cron_mode')) {
            app(TaskScheduler::class)
                ->add('core.logs-cleanup', fn() => $this->cleanupOldLogs())
                ->daily()
                ->label('admin-diagnostics.scheduler.tasks.logs_cleanup');
        } else {
            cache()->callback(
                self::CACHE_KEY,
                function () {
                    $this->cleanupOldLogs();
                },
                self::CACHE_TTL,
            );
        }
    }

    protected function normalizeLoggerName(string $name): string
    {
        $name = strtolower(trim($name));

        return $name !== '' ? $name : 'flute';
    }

    private static function crashReportProcessor(): callable
    {
        $isMonolog3 = class_exists(\Monolog\LogRecord::class);

        return static function ($record) use ($isMonolog3) {
            if ($isMonolog3) {
                /** @var \Monolog\LogRecord $record */
                $level = $record->level->value;
                $context = $record->context;
                $channel = $record->channel;
                $message = $record->message;
                $extra = $record->extra;
            } else {
                /** @var array{level: int, context: array<string, mixed>, channel: string, message: string, extra: array<string, mixed>} $record */
                $level = $record['level'];
                $context = $record['context'];
                $channel = $record['channel'];
                $message = $record['message'];
                $extra = $record['extra'];
            }

            /** @var int $level */
            /** @var string $channel */
            /** @var string $message */
            /** @var array<string, mixed> $context */
            /** @var array<string, mixed> $extra */

            $errorThreshold = $isMonolog3 ? \Monolog\Level::Error->value : 400;

            if ($level < $errorThreshold) {
                return $record;
            }

            if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
                if (( $context['crash_report'] ?? null ) === false) {
                    return $record;
                }

                CrashReportService::capture($context['exception'], [
                    'source' => 'log.' . $channel,
                ]);

                return $record;
            }

            if (( $context['crash_report'] ?? false ) !== true) {
                return $record;
            }

            $text = trim($message);

            CrashReportService::capture(
                new \ErrorException(
                    $text,
                    0,
                    E_ERROR,
                    (string) ( $extra['file'] ?? __FILE__ ),
                    (int) ( $extra['line'] ?? 0 ),
                ),
                ['source' => 'log.' . $channel],
            );

            return $record;
        };
    }

    protected function createDynamicLogger(string $name): void
    {
        $safeName = preg_replace('/[^a-z0-9._-]+/i', '_', $name) ?: 'flute';
        $safeName = substr($safeName, 0, 64);

        $logsDir = rtrim((string) path('storage/logs'), '/\\');
        if (!is_dir($logsDir) && !@mkdir($logsDir, 0o755, true) && !is_dir($logsDir)) {
            throw new Exception('Unable to create logs directory: ' . $logsDir);
        }

        $logFile = $logsDir . '/' . $safeName . '.log';
        $logLevel = (int) ( config('logging.dynamic_level') ?? self::DEFAULT_DYNAMIC_LEVEL );

        $this->addLogger($name, $logFile, $logLevel);
    }
}
