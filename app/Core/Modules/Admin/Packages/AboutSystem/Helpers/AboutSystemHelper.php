<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Helpers;

use Flute\Core\App;
use Flute\Core\Delivery\RuntimeAdvisor;
use Flute\Core\Update\Package\PackageRuntime;

class AboutSystemHelper
{
    public static function getSystemInfo(): array
    {
        return [
            'version' => App::VERSION,
            'author' => 'FlamesONE',
            'project_link' => 'https://github.com/Flute-CMS/cms',
            'license' => 'PolyForm Shield License 1.0.0',
            'framework' => 'Flute CMS',
        ];
    }

    public static function getPhpInfo(): array
    {
        $info = [
            'version' => PHP_VERSION,
            'ioncube_loaded' => PackageRuntime::loaderLoaded(),
            'ioncube_version' => PackageRuntime::loaderVersion(),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time') . ' seconds',
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
        ];

        if (extension_loaded('Zend OPcache') || extension_loaded('opcache')) {
            if (function_exists('opcache_get_status')) {
                $opcacheStatus = @opcache_get_status(false);
                if ($opcacheStatus !== false) {
                    $info['opcache'] = $opcacheStatus['opcache_enabled'] ? 'Enabled' : 'Disabled';
                } else {
                    $info['opcache'] = 'Disabled';
                }
            } else {
                $info['opcache'] = 'Disabled';
            }
        } else {
            $info['opcache'] = 'Not Loaded';
        }

        if (version_compare(PHP_VERSION, '8.0.0', '>=')) {
            if (extension_loaded('Zend OPcache') || extension_loaded('opcache')) {
                $jitEnabled = false;
                if (function_exists('opcache_get_status')) {
                    $status = @opcache_get_status(false);
                    if (
                        $status !== false
                        && isset($status['jit']['buffer_size'])
                        && $status['jit']['buffer_size'] > 0
                    ) {
                        $jitEnabled = true;
                    }
                }
                if (!$jitEnabled) {
                    $jitEnabled = (int) ini_get('opcache.jit_buffer_size') > 0;
                }
                $info['jit'] = $jitEnabled ? 'Enabled' : 'Disabled';
            } else {
                $info['jit'] = 'Not Available';
            }
        }

        return $info;
    }

    public static function getServerInfo(): array
    {
        $path = BASE_PATH;

        $diskTotal = disk_total_space($path) ?: 0.0;
        $diskFree = disk_free_space($path) ?: 0.0;
        $diskUsed = $diskTotal - $diskFree;
        $diskPct = $diskTotal > 0 ? round(( $diskUsed / $diskTotal ) * 100) : 0;

        return [
            'operating_system' =>
                PHP_OS
                    . ' '
                    . php_uname('r')
                    . ( ini_get('open_basedir') === '' && is_file('/.dockerenv') ? ' (Docker)' : '' ),
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'database' => self::detectDatabaseDriver(),
            'server_protocol' => $_SERVER['SERVER_PROTOCOL'] ?? 'Unknown',
            'server_name' => self::serverName(),
            'server_port' => $_SERVER['SERVER_PORT'] ?? 'Unknown',
            'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown',
            'disk_total_space' => self::formatBytes((int) $diskTotal),
            'disk_free_space' => self::formatBytes((int) $diskFree),
            'disk_used_space' => self::formatBytes((int) $diskUsed),
            'disk_usage_percent' => $diskPct . '%',
        ];
    }

    /** A server bound to every address reports 0.0.0.0 or ::, which names nothing: the host the site is opened on does. */
    private static function serverName(): string
    {
        $name = (string) ( $_SERVER['SERVER_NAME'] ?? '' );
        if (!in_array($name, ['', '0.0.0.0', '::', '[::]'], true)) {
            return $name;
        }

        try {
            return (string) request()->getHost();
        } catch (\Throwable) {
            return (string) gethostname();
        }
    }

    public static function getResourceUsage(): array
    {
        $loads = ( function_exists('sys_getloadavg') ? sys_getloadavg() : false ) ?: [0, 0, 0];

        $meminfo = (string) @file_get_contents('/proc/meminfo');
        preg_match('/MemTotal:\s+(\d+)\s*kB/', $meminfo, $mt);
        preg_match('/MemAvailable:\s+(\d+)\s*kB/', $meminfo, $ma);

        $totalKb = isset($mt[1]) ? (int) $mt[1] : 0;
        $availKb = isset($ma[1]) ? (int) $ma[1] : 0;
        $usedKb = max(0, $totalKb - $availKb);
        $pct = $totalKb > 0 ? round(( $usedKb / $totalKb ) * 100) : 0;

        return [
            'cpu_load' => [
                '1min' => $loads[0],
                '5min' => $loads[1],
                '15min' => $loads[2],
            ],
            'ram' => [
                'total' => $totalKb * 1024,
                'used' => $usedKb * 1024,
                'available' => $availKb * 1024,
                'percent' => $pct,
            ],
        ];
    }

    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        return format_bytes($bytes, $precision);
    }

    public static function getRequiredExtensions(): array
    {
        $requiredExtensions = [
            'pdo' => ['required' => true, 'description' => 'PHP Data Objects for database connectivity'],
            'pdo_mysql' => ['required' => true, 'description' => 'PDO driver for MySQL databases'],
            'mbstring' => ['required' => true, 'description' => 'Multibyte string support'],
            'json' => ['required' => true, 'description' => 'JSON support'],
            'openssl' => ['required' => true, 'description' => 'Secure communications and cryptography'],
            'curl' => ['required' => true, 'description' => 'Client URL Library for API calls'],
            'fileinfo' => ['required' => true, 'description' => 'File information detection'],
            'ctype' => ['required' => true, 'description' => 'Character type checking functions'],
            'tokenizer' => ['required' => true, 'description' => 'PHP code tokenizer'],

            'zip' => ['required' => false, 'description' => 'ZIP archive handling'],
            'gd' => ['required' => false, 'description' => 'Graphics library for image processing'],
            'intl' => ['required' => false, 'description' => 'Internationalization functions'],
            'simplexml' => ['required' => false, 'description' => 'SimpleXML support for XML parsing'],
            'xml' => ['required' => false, 'description' => 'Core XML parsing support'],
            'session' => ['required' => false, 'description' => 'Session management'],
            'bcmath' => ['required' => false, 'description' => 'Arbitrary precision mathematics library'],
            'gmp' => ['required' => false, 'description' => 'GNU Multiple Precision support for big integers'],
            'opcache' => [
                'required' => false,
                'description' => 'Improves PHP performance by storing precompiled script bytecode',
            ],
        ];

        $loadedExtensions = get_loaded_extensions();
        $result = [];

        foreach ($requiredExtensions as $extension => $info) {
            if ($extension === 'opcache') {
                $isLoaded = extension_loaded('Zend OPcache') || extension_loaded('opcache');
            } else {
                $isLoaded = in_array(strtolower($extension), array_map('strtolower', $loadedExtensions));
            }

            $result[$extension] = [
                'loaded' => $isLoaded,
                'required' => $info['required'],
                'description' => $info['description'],
            ];
        }

        return $result;
    }

    public static function checkPhpVersion(): bool
    {
        return version_compare(PHP_VERSION, '8.0.0', '>=');
    }

    /** @return array<string, string> */
    public static function getPhpSettingWarnings(): array
    {
        $out = [];
        foreach (RuntimeAdvisor::advise(RuntimeAdvisor::current()) as $item) {
            $out[$item['key']] = (string) __('delivery.' . $item['key'] . '.title', $item['params']);
        }

        return $out;
    }

    /** An unlimited memory_limit (-1) reads as 0 %, not as a negative share. */
    public static function memoryPercent(int $current, int $limit): int|float
    {
        return $limit > 0 ? min(100, round(( $current / $limit ) * 100)) : 0;
    }

    public static function getSystemHealth(): array
    {
        $currentMemory = memory_get_usage(true);
        $memoryLimit = self::convertToBytes(ini_get('memory_limit'));

        $diskTotal = disk_total_space(__DIR__) ?: 0.0;
        $diskFree = disk_free_space(__DIR__) ?: 0.0;
        $diskUsed = $diskTotal - $diskFree;

        return [
            'memory_usage' => [
                'current' => $currentMemory,
                'limit' => $memoryLimit,
                'formatted' => self::formatBytes($currentMemory) . ' / ' . ini_get('memory_limit'),
                'percentage' => self::memoryPercent($currentMemory, $memoryLimit),
            ],
            'disk_usage' => [
                'total' => $diskTotal,
                'free' => $diskFree,
                'used' => $diskUsed,
                'formatted' => self::formatBytes((int) $diskUsed) . ' / ' . self::formatBytes((int) $diskTotal),
                'percentage' => $diskTotal > 0 ? round(( $diskUsed / $diskTotal ) * 100) : 0,
            ],
        ];
    }

    /**
     * Check writable permissions on critical directories.
     *
     * @return array<string, array{path: string, writable: bool, owner: string, perms: string, hint: string}>
     */
    public static function getDirectoryPermissions(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return [];
        }

        $dirs = [
            'storage' => [
                'path' => BASE_PATH . 'storage',
                'hint' => __('admin-about-system.dirs.hint.storage'),
            ],
            'storage/logs' => [
                'path' => BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'logs',
                'hint' => __('admin-about-system.dirs.hint.logs'),
            ],
            'storage/app/cache' => [
                'path' => BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache',
                'hint' => __('admin-about-system.dirs.hint.cache'),
            ],
            'storage/app/views' => [
                'path' => \Flute\Core\Template\Template::compiledDirectory(),
                'hint' => __('admin-about-system.dirs.hint.views'),
            ],
            'storage/app' => [
                'path' => BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'app',
                'hint' => __('admin-about-system.dirs.hint.app'),
            ],
            'config' => [
                'path' => BASE_PATH . 'config',
                'hint' => __('admin-about-system.dirs.hint.config'),
            ],
        ];

        $results = [];

        foreach ($dirs as $key => $info) {
            $path = $info['path'];

            if (!is_dir($path)) {
                $results[$key] = [
                    'path' => $key,
                    'writable' => false,
                    'owner' => '-',
                    'perms' => '-',
                    'group_writable' => false,
                    'hint' => $info['hint'],
                    'problem' => __('admin-about-system.dirs.missing'),
                ];

                continue;
            }

            $stat = @stat($path);
            $perms = $stat ? decoct($stat['mode'] & 0o7777) : '?';
            $ownerInfo = function_exists('posix_getpwuid') && $stat ? posix_getpwuid($stat['uid']) : null;
            $groupInfo = function_exists('posix_getgrgid') && $stat ? posix_getgrgid($stat['gid']) : null;
            $owner =
                ( $ownerInfo['name'] ?? $stat['uid'] ?? '?' ) . ':' . ( $groupInfo['name'] ?? $stat['gid'] ?? '?' );
            $writable = is_writable($path);
            $groupWritable = $stat ? (bool) ( $stat['mode'] & 0o020 ) : false;

            $problem = null;
            if (!$writable) {
                $problem = __('admin-about-system.dirs.not_writable', ['user' => self::getCurrentProcessUser()]);
            } elseif ($stat && $stat['mode'] & 0o002) {
                $problem = __('admin-about-system.dirs.world_writable', ['user' => self::getCurrentProcessUser()]);
            } elseif (!$groupWritable && $stat) {
                // Only warn about group-writable if the directory is owned by a different user
                // than the web server (e.g., root owns it, but www-data needs to write).
                $currentUid = function_exists('posix_getuid') ? posix_getuid() : null;
                if ($currentUid !== null && $stat['uid'] !== $currentUid) {
                    $ownerName = $ownerInfo['name'] ?? (string) $stat['uid'];
                    $problem = __('admin-about-system.dirs.not_group_writable', [
                        'owner' => $ownerName,
                        'user' => self::getCurrentProcessUser(),
                    ]);
                }
            }

            $results[$key] = [
                'path' => $key,
                'writable' => $writable,
                'owner' => $owner,
                'perms' => $perms,
                'group_writable' => $groupWritable,
                'hint' => $info['hint'],
                'problem' => $problem,
            ];
        }

        return $results;
    }

    private static function getCurrentProcessUser(): string
    {
        if (function_exists('posix_getpwuid')) {
            $info = posix_getpwuid(posix_getuid());
            if ($info) {
                return $info['name'];
            }
        }

        return get_current_user();
    }

    private static function detectDatabaseDriver(): string
    {
        $dbConfig = config('database.connections.default');
        if (!is_object($dbConfig) || !isset($dbConfig->driver)) {
            return 'Unknown';
        }

        $dbType = explode('\\', $dbConfig->driver);

        return str_replace('Driver', '', end($dbType));
    }

    public static function convertToBytes(string $val): int
    {
        $val = trim($val);
        if ($val === '') {
            return 0;
        }
        $last = strtolower($val[strlen($val) - 1]);
        $val = (int) $val;

        switch ($last) {
            case 'g':
                $val *= 1024;
            // no break
            case 'm':
                $val *= 1024;
            // no break
            case 'k':
                $val *= 1024;
        }

        return $val;
    }
}
