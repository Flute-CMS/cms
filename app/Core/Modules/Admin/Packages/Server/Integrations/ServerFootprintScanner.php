<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations;

use Flute\Admin\Packages\Server\Support\KeyValuesParser;

/**
 * Pure part of the auto-scan: no panel, cache or DB access; the caller hands in ServerFiles.
 */
final class ServerFootprintScanner
{
    /** Where Source/GoldSource addon loaders live, per game layout. */
    private const ADDON_ROOTS = [
        '/game/csgo/addons',
        '/csgo/addons',
        '/cstrike/addons',
        '/tf/addons',
        '/left4dead2/addons',
        '/addons',
    ];

    /** Metamod-level dirs that are infrastructure, not plugins. */
    private const INFRA_DIRS = [
        'configs',
        'data',
        'logs',
        'translations',
        'utils',
        'metamod',
        'counterstrikesharp',
        'swiftlys2',
        'sourcemod',
        'amxmodx',
        'disabled',
    ];

    /**
     * @param list<callable(ServerFiles): list<array<string, mixed>>> $detectors
     * @param array<string, array<string, mixed>>|null $plugins {@see IntegrationCatalog::catalog()}; null = what modules registered
     */
    public function __construct(
        private readonly array $detectors = [],
        private readonly ?array $plugins = null,
    ) {
    }

    /** @return array{integration: string, title: string, extras?: string}|null */
    private function section(string $name): ?array
    {
        return IntegrationCatalog::section($name, $this->plugins);
    }

    /**
     * @return array{root: ?string, plugins: array<string, list<string>>, suggestions: list<array<string, mixed>>, link: ?array{plugin: string, command: string}}|null
     *         null when nothing recognisable was found (no addons dir, no plugins dir)
     */
    public function scan(ServerFiles $files): ?array
    {
        $root = null;
        foreach (self::ADDON_ROOTS as $candidate) {
            if ($files->list($candidate) !== []) {
                $root = $candidate;

                break;
            }
        }

        $plugins = $root !== null ? $this->addonPlugins($files, $root) : [];
        // Bukkit/Paper/Velocity servers keep jars in /plugins.
        $jars = $files->files('/plugins', '.jar');
        if ($jars !== []) {
            $plugins['Plugins'] = $jars;
        }

        $suggestions = $root !== null
            ? array_merge(
                $this->databasesCfg($files, $root),
                $this->swiftlyDatabases($files, $root, $plugins['SwiftlyS2'] ?? []),
                $this->amxSqlCfg($files, $root, $plugins),
            )
            : [];

        foreach ($this->detectors as $detector) {
            foreach ($detector($files) as $suggestion) {
                if (is_array($suggestion) && isset($suggestion['integration'], $suggestion['host'])) {
                    $suggestions[] = $suggestion
                    + [
                        'key' => 'det:' . $suggestion['integration'],
                        'title' => $suggestion['integration'],
                        'module' => null,
                        'known' => true,
                        'port' => 3306,
                        'database' => '',
                        'user' => '',
                        'password' => '',
                        'extras' => [],
                    ];
                }
            }
        }

        if ($root === null && $plugins === [] && $suggestions === []) {
            return null;
        }

        return [
            'root' => $root,
            'plugins' => array_filter($plugins),
            'suggestions' => $suggestions,
            'link' => IntegrationCatalog::linkPlugin($plugins),
        ];
    }

    /** @return array<string, list<string>> */
    private function addonPlugins(ServerFiles $files, string $root): array
    {
        return [
            'Metamod' => array_values(array_filter(
                $files->dirs($root),
                static fn(string $dir): bool => !in_array(strtolower($dir), self::INFRA_DIRS, true),
            )),
            'CounterStrikeSharp' => $files->dirs($root . '/counterstrikesharp/plugins'),
            'SwiftlyS2' => $files->dirs($root . '/swiftlys2/plugins'),
            'SourceMod' => $files->files($root . '/sourcemod/plugins', '.smx'),
            'AMX Mod X' => $files->files($root . '/amxmodx/plugins', '.amxx'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function databasesCfg(ServerFiles $files, string $root): array
    {
        $sections = [];
        foreach ([$root . '/configs/databases.cfg', $root . '/sourcemod/configs/databases.cfg'] as $path) {
            $raw = $files->read($path);
            if ($raw === null) {
                continue;
            }

            $parsed = KeyValuesParser::parse($raw);
            $tree = is_array($parsed['Databases'] ?? null) ? $parsed['Databases'] : $parsed;

            foreach ($tree as $name => $spec) {
                if (is_array($spec) && !IntegrationCatalog::isIgnoredSection((string) $name)) {
                    $sections[(string) $name] = $spec;
                }
            }
        }

        $suggestions = [];
        foreach ($sections as $name => $spec) {
            $suggestion = $this->suggestion(
                $name,
                (string) ( $spec['host'] ?? '' ),
                (int) ( $spec['port'] ?? 0 ),
                (string) ( $spec['database'] ?? '' ),
                (string) ( $spec['user'] ?? '' ),
                (string) ( $spec['pass'] ?? $spec['password'] ?? '' ),
            );
            if ($suggestion === null) {
                continue;
            }

            if (( $this->section($name)['extras'] ?? '' ) === 'lr_table') {
                $table = $this->levelsRanksTable($files, $root);
                if ($table !== null) {
                    $suggestion['extras']['table_name'] = $table;
                }
            }

            $suggestions[] = $suggestion;
        }

        return $suggestions;
    }

    /**
     * A SwiftlyS2 plugin's connection, named after its folder: that is what a module lists in its sections.
     *
     * @param list<string> $plugins
     * @return list<array<string, mixed>>
     */
    private function swiftlyDatabases(ServerFiles $files, string $root, array $plugins): array
    {
        $suggestions = [];
        foreach (SwiftlyDatabases::byPlugin($files, $root, $plugins) as $plugin => $db) {
            // The default connection handed to a plugin that never named one is offered only to a plugin a module knows.
            if ($db['guessed'] && $this->section($plugin) === null) {
                continue;
            }
            $suggestion = $this->suggestion(
                $plugin,
                $db['host'],
                $db['port'],
                $db['database'],
                $db['user'],
                $db['password'],
            );
            if ($suggestion !== null) {
                $suggestions[] = $suggestion;
            }
        }

        return $suggestions;
    }

    /**
     * AMX Mod X keeps one shared DB in configs/sql.cfg (amx_sql_* cvars); it
     * belongs to AMXBans when that plugin is installed.
     *
     * @param array<string, list<string>> $plugins
     * @return list<array<string, mixed>>
     */
    private function amxSqlCfg(ServerFiles $files, string $root, array $plugins): array
    {
        $hasAmxBans = array_filter(
            $plugins['AMX Mod X'] ?? [],
            static fn(string $p): bool => stripos($p, 'amxbans') === 0,
        );
        $raw = $hasAmxBans !== [] ? $files->read($root . '/amxmodx/configs/sql.cfg') : null;
        if ($raw === null) {
            return [];
        }

        $cvars = [];
        if (preg_match_all('/^\s*(amx_sql_\w+)\s+"?([^"\r\n]*)"?/mi', $raw, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $key, $value]) {
                $cvars[strtolower($key)] = trim($value);
            }
        }

        $host = $cvars['amx_sql_host'] ?? '';
        $port = 0;
        if (str_contains($host, ':')) {
            [$host, $portRaw] = explode(':', $host, 2);
            $port = (int) $portRaw;
        }

        $suggestion = $this->suggestion(
            'amxbans',
            $host,
            $port,
            $cvars['amx_sql_db'] ?? '',
            $cvars['amx_sql_user'] ?? '',
            $cvars['amx_sql_pass'] ?? '',
        );

        return $suggestion !== null ? [$suggestion] : [];
    }

    /** @return array<string, mixed>|null */
    private function suggestion(
        string $name,
        string $host,
        int $port,
        string $database,
        string $user,
        string $password,
    ): ?array {
        $host = trim($host);
        $database = trim($database);
        if ($host === '' || $database === '') {
            return null;
        }

        $meta = $this->section($name);

        return [
            'key' => 'db:' . $name,
            'section' => $name,
            'integration' => $meta['integration'] ?? $name,
            'title' => $meta['title'] ?? $name,
            'module' => null,
            'known' => $meta !== null,
            'host' => $host,
            'port' => $port > 0 ? $port : 3306,
            'database' => $database,
            'user' => trim($user),
            'password' => $password,
            'extras' => [],
        ];
    }

    private function levelsRanksTable(ServerFiles $files, string $root): ?string
    {
        $raw = $files->read($root . '/configs/levels_ranks/settings.ini');
        if ($raw === null) {
            return null;
        }

        $parsed = KeyValuesParser::parse($raw);
        $settings = is_array($parsed['LR_Settings'] ?? null) ? $parsed['LR_Settings'] : $parsed;
        $main = is_array($settings['MainSettings'] ?? null) ? $settings['MainSettings'] : $settings;
        $table = trim((string) ( $main['lr_table'] ?? '' ));

        return $table !== '' ? $table : null;
    }
}
