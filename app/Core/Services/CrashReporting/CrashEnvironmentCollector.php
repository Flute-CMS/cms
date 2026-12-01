<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

use Flute\Core\App;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Theme\ThemeManager;

class CrashEnvironmentCollector
{
    public function collectEnvironment(): array
    {
        $env = [
            'os' => PHP_OS_FAMILY,
            'sapi' => PHP_SAPI,
            'php_version_full' => PHP_VERSION,
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true),
            'memory_limit' => (string) ini_get('memory_limit'),
            'timezone' => date_default_timezone_get(),
        ];

        $server = $_SERVER['SERVER_SOFTWARE'] ?? null;
        if (is_string($server) && $server !== '') {
            $env['server_software'] = $server;
        }

        try {
            $extensions = get_loaded_extensions();
            sort($extensions);
            $env['php_extensions'] = $extensions;
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }

        $dbDriver = $this->detectDbDriver();
        if ($dbDriver !== null) {
            $env['db_driver'] = $dbDriver;
        }

        return $env;
    }

    public function detectDbDriver(): ?string
    {
        try {
            $app = App::getInstance();
            if (!$app->has(ConfigurationService::class)) {
                return null;
            }

            /** @var ConfigurationService $cfg */
            $cfg = $app->get(ConfigurationService::class);

            $driver = $cfg->get('database.driver');
            if (is_string($driver) && $driver !== '') {
                return $driver;
            }

            $connection = $cfg->get('database.default');
            if (is_string($connection) && $connection !== '') {
                $connDriver = $cfg->get("database.connections.{$connection}.driver");
                if (is_string($connDriver) && $connDriver !== '') {
                    return $connDriver;
                }
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }

        return null;
    }

    public function collectSafeRequestInfo(): array
    {
        $info = [];

        $safeHeaders = [
            'HTTP_CONTENT_TYPE' => 'content_type',
            'HTTP_ACCEPT' => 'accept',
            'HTTP_X_REQUESTED_WITH' => 'x_requested_with',
            'HTTP_ACCEPT_LANGUAGE' => 'accept_language',
            'CONTENT_TYPE' => 'content_type',
        ];

        foreach ($safeHeaders as $serverKey => $name) {
            $val = $_SERVER[$serverKey] ?? null;
            if (is_string($val) && $val !== '' && !isset($info[$name])) {
                $info[$name] = $val;
            }
        }

        $info['is_ajax'] =
            isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $info['is_cli'] = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';

        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $info['scheme'] = $scheme;

        return $info;
    }

    public function getModulesList(): array
    {
        try {
            $app = App::getInstance();
            if (!$app->has(ModuleManager::class)) {
                return [];
            }

            if (!$app->isBooted()) {
                return [];
            }

            /** @var ModuleManager $manager */
            $manager = $app->get(ModuleManager::class);
            $modules = [];

            $active = $manager->getActive();
            if (!is_iterable($active)) {
                return [];
            }

            foreach ($active as $module) {
                if (!$module instanceof ModuleInformation) {
                    continue;
                }
                $modules[$module->key] = $module->version ?? '1.0.0';
            }

            return $modules;
        } catch (\Throwable) {
            return [];
        }
    }

    public function getThemesList(): array
    {
        try {
            $app = App::getInstance();
            if (!$app->has(ThemeManager::class)) {
                return [];
            }

            if (!$app->isBooted()) {
                return [];
            }

            /** @var ThemeManager $themeManager */
            $themeManager = $app->get(ThemeManager::class);
            $themes = [];

            $installed = $themeManager->getInstalledThemes();
            if (!is_iterable($installed)) {
                return [];
            }

            foreach ($installed as $theme) {
                if (!is_object($theme)) {
                    continue;
                }
                $key = property_exists($theme, 'key') ? $theme->key : null;
                if (!is_string($key) || $key === '') {
                    continue;
                }
                $version = isset($theme->version) && is_string($theme->version) ? $theme->version : '1.0.0';
                $themes[$key] = $version;
            }

            return $themes;
        } catch (\Throwable) {
            return [];
        }
    }
}
