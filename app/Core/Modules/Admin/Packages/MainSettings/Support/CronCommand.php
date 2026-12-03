<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Support;

/**
 * The crontab line for `cron:run`, with the php binary the server would run it with.
 */
final class CronCommand
{
    /** @return array{line: string, php: string, reliable: bool} */
    public static function build(): array
    {
        // Finding the php binary forks a shell and starts php: once a day, not on every visit of the settings.
        $found = cache()->callback('admin.cron.php_binary', self::detectPhp(...), 86400);
        [$phpPath, $phpIsEnv, $isReliable] = is_array($found) && count($found) === 3
            ? array_values($found)
            : ['/usr/bin/env php', true, false];

        $fluteCommand = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'flute');

        if (!$fluteCommand) {
            $fluteCommand = rtrim(BASE_PATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'flute';
        }

        $phpCmdPart = $phpIsEnv ? $phpPath : '"' . $phpPath . '"';

        return [
            'line' => "* * * * * {$phpCmdPart} \"{$fluteCommand}\" cron:run >> /dev/null 2>&1",
            'php' => (string) $phpPath,
            'reliable' => (bool) $isReliable,
        ];
    }

    /** @return array{0: string, 1: bool, 2: bool} */
    private static function detectPhp(): array
    {
        $phpPath = null;

        if (PHP_SAPI === 'cli') {
            $phpPath = PHP_BINARY;
        }

        if (!$phpPath && function_exists('shell_exec')) {
            $discoverCommands = ['command -v php 2>/dev/null', 'which php 2>/dev/null'];

            foreach ($discoverCommands as $cmd) {
                $detected = trim((string) @shell_exec($cmd));
                if ($detected && @is_executable($detected)) {
                    $phpPath = $detected;
                    break;
                }
            }
        }

        if (!$phpPath && defined('PHP_BINDIR')) {
            $bindir = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR);
            $candidate = $bindir . DIRECTORY_SEPARATOR . ( stripos(PHP_OS, 'WIN') === 0 ? 'php.exe' : 'php' );
            if (@is_file($candidate) && @is_executable($candidate)) {
                $phpPath = $candidate;
            }
        }

        if (!$phpPath) {
            $fallbacks = [
                '/opt/homebrew/bin/php',
                '/usr/local/bin/php',
                '/usr/bin/php',
            ];

            foreach ($fallbacks as $fb) {
                if (@is_executable($fb)) {
                    $phpPath = $fb;
                    break;
                }
            }
        }

        if (!$phpPath) {
            $phpPath = '/usr/bin/env php';
        }

        $phpIsEnv = $phpPath === '/usr/bin/env php';
        $isReliable = false;

        if (!$phpIsEnv && @is_executable($phpPath) && function_exists('shell_exec')) {
            $sapi = @shell_exec(escapeshellarg($phpPath) . ' -r ' . escapeshellarg('echo PHP_SAPI;'));
            if (is_string($sapi) && trim($sapi) === 'cli') {
                $isReliable = true;
            }
        }

        return [$phpPath, $phpIsEnv, $isReliable];
    }
}
