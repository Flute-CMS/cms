<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\Packages\Server\Integrations\ServerFiles;
use Flute\Admin\Packages\Server\Integrations\ServerFootprintScanner;
use Flute\Admin\Packages\Server\Integrations\SwiftlyDatabases;
use Flute\Tests\Support\FluteTestCase;

/**
 * Panel auto-detect against fixture file trees shaped like the Pterodactyl
 * client API sees them (paths from the server root).
 */
final class ServerFootprintScannerTest extends FluteTestCase
{
    public function test_cs2_server_yields_db_integrations_plugins_and_link(): void
    {
        $scan = $this->scan([
            '/game/csgo/addons/metamod/metaplugins.ini' => 'x',
            '/game/csgo/addons/FluteCS2Connect/FluteCS2Connect.vdf' => 'x',
            '/game/csgo/addons/counterstrikesharp/plugins/FluteCS2Connect/FluteCS2Connect.dll' => 'x',
            '/game/csgo/addons/counterstrikesharp/plugins/K4-System/K4-System.dll' => 'x',
            '/game/csgo/addons/configs/databases.cfg' => <<<'KV'
                "Databases"
                {
                    "driver_default" "mysql"
                    "levels_ranks"
                    {
                        "driver" "mysql"
                        "host" "db.example.com"
                        "database" "lr"
                        "user" "lr_user"
                        "pass" "s3cret"
                        "port" "3307"
                    }
                    "admin_system" { "host" "db.example.com" "database" "as" "user" "u" "pass" "p" }
                    "storage-local" { "driver" "sqlite" "database" "sourcemod-local" }
                    "my_plugin" { "host" "10.0.0.5" "database" "mine" "user" "u" "pass" "p" }
                }
                KV,
            '/game/csgo/addons/configs/levels_ranks/settings.ini' => '"LR_Settings" { "MainSettings" { "lr_table" "lvl_base" } }',
        ]);

        self::assertNotNull($scan);
        self::assertSame('/game/csgo/addons', $scan['root']);
        self::assertSame(['FluteCS2Connect', 'K4-System'], $scan['plugins']['CounterStrikeSharp']);
        self::assertSame(['FluteCS2Connect'], $scan['plugins']['Metamod'], 'infra dirs are not plugins');
        self::assertSame(['plugin' => 'FluteCS2Connect', 'command' => 'css_flute_setup'], $scan['link']);

        $byKey = array_column($scan['suggestions'], null, 'key');
        self::assertSame(['db:levels_ranks', 'db:admin_system', 'db:my_plugin'], array_keys($byKey));

        $lr = $byKey['db:levels_ranks'];
        self::assertSame('LR', $lr['integration']);
        self::assertSame('Levels Ranks', $lr['title']);
        self::assertSame(['db.example.com', 3307, 'lr', 'lr_user', 's3cret'], [
            $lr['host'],
            $lr['port'],
            $lr['database'],
            $lr['user'],
            $lr['password'],
        ]);
        self::assertSame(['table_name' => 'lvl_base'], $lr['extras']);
        self::assertSame(3306, $byKey['db:admin_system']['port'], 'missing port defaults to 3306');
        self::assertFalse($byKey['db:my_plugin']['known'], 'unknown sections are offered but flagged');
    }

    public function test_sourcemod_and_amxx_servers(): void
    {
        $source = $this->scan(['/cstrike/addons/sourcemod/plugins/flute_connect.smx' => 'x']);
        self::assertSame(['flute_connect'], $source['plugins']['SourceMod']);
        self::assertSame('sm_flute_setup', $source['link']['command']);

        $gold = $this->scan([
            '/cstrike/addons/amxmodx/plugins/flute_cs16_connect_revoice.amxx' => 'x',
            '/cstrike/addons/amxmodx/plugins/amxbans_core.amxx' => 'x',
            '/cstrike/addons/amxmodx/configs/sql.cfg' =>
                "amx_sql_host \"127.0.0.1:3310\"\namx_sql_user \"bans\"\n"
                    . "amx_sql_pass \"pw\"\namx_sql_db \"amxbans\"\n",
        ]);
        self::assertSame('flute_setup', $gold['link']['command']);
        self::assertCount(1, $gold['suggestions']);
        self::assertSame('amxbans', $gold['suggestions'][0]['integration'], 'no module claimed the section');
        self::assertSame(['127.0.0.1', 3310, 'amxbans'], [
            $gold['suggestions'][0]['host'],
            $gold['suggestions'][0]['port'],
            $gold['suggestions'][0]['database'],
        ]);
    }

    public function test_minecraft_server_and_module_detector(): void
    {
        $detector = static function (ServerFiles $files): array {
            $raw = $files->read('/plugins/LiteBans/config.yml');

            return (
                $raw === null
                    ? []
                    : [[
                        'key' => 'mc:litebans',
                        'integration' => 'LiteBans',
                        'host' => 'mc-db',
                        'database' => 'litebans',
                    ]]
            );
        };

        $scan = $this->scan([
            '/plugins/FluteMCLink-1.1.0.jar' => 'x',
            '/plugins/LuckPerms.jar' => 'x',
            '/plugins/LiteBans/config.yml' => 'sql: {}',
            '/server.properties' => 'x',
        ], [$detector]);

        self::assertNull($scan['root']);
        self::assertSame(['FluteMCLink-1.1.0', 'LuckPerms'], $scan['plugins']['Plugins']);
        self::assertSame('flutelink setup', $scan['link']['command']);
        self::assertSame('LiteBans', $scan['suggestions'][0]['integration']);
        self::assertSame(3306, $scan['suggestions'][0]['port'], 'detector rows get the scan defaults');
    }

    public function test_swiftly_plugin_gets_the_connection_its_config_names(): void
    {
        $scan = $this->scan([
            '/game/csgo/addons/swiftlys2/plugins/K4-LevelRanks/K4-LevelRanks.dll' => 'x',
            '/game/csgo/addons/swiftlys2/plugins/NoDatabase/NoDatabase.dll' => 'x',
            '/game/csgo/addons/swiftlys2/configs/database.jsonc' => <<<'JSONC'
                {
                    // the stock file
                    "default_connection": "host",
                    "connections": {
                        "host": "mysql://lr_user:p@ss@db.example.com:3307/lr",
                        /* a second server */
                        "local": "sqlite://data/local.db",
                    },
                }
                JSONC,
            '/game/csgo/addons/swiftlys2/configs/plugins/K4-LevelRanks/config.json' => '{"K4Ranks": {"Database": {"Connection": "host", "PurgeDays": 30}}}',
            '/game/csgo/addons/swiftlys2/configs/plugins/NoDatabase/config.jsonc' => '{"Main": {"Enabled": true}}',
        ]);

        self::assertNotNull($scan);
        self::assertSame(['K4-LevelRanks', 'NoDatabase'], $scan['plugins']['SwiftlyS2']);
        self::assertSame(['db:K4-LevelRanks'], array_column($scan['suggestions'], 'key'));

        $lr = $scan['suggestions'][0];
        self::assertSame(['LR', 'Levels Ranks', true], [$lr['integration'], $lr['title'], $lr['known']]);
        self::assertSame(['db.example.com', 3307, 'lr', 'lr_user', 'p@ss'], [
            $lr['host'],
            $lr['port'],
            $lr['database'],
            $lr['user'],
            $lr['password'],
        ]);
    }

    public function test_swiftly_plugin_without_a_connection_setting_gets_the_one_named_after_it_or_the_default(): void
    {
        $tree = [
            '/s/swiftlys2/configs/database.jsonc' => '{"default_connection": "host", "connections": {"host": "mysql://u:p@h/main", "admins": "mysql://a:p@h/adm"}}',
            '/s/swiftlys2/configs/plugins/Admins/config.jsonc' => '{"Admins": {"Enabled": true}}',
            '/s/swiftlys2/configs/plugins/Economy/config.jsonc' => '{"Main": {"DatabaseConnection": "host"}}',
        ];
        $files = new ServerFiles(
            static fn(): array => [],
            static fn(string $path): string => $tree[$path] ?? throw new \RuntimeException('not found'),
        );

        $found = SwiftlyDatabases::byPlugin($files, '/s', ['Admins', 'Economy', 'CS2_Admin']);

        self::assertSame(
            ['Admins' => ['adm', false], 'Economy' => ['main', false], 'CS2_Admin' => ['main', true]],
            array_map(static fn(array $c): array => [$c['database'], $c['guessed']], $found),
        );
    }

    public function test_swiftly_connection_forms(): void
    {
        self::assertSame(
            ['host' => 'db', 'port' => 0, 'database' => 'stats', 'user' => 'u', 'password' => ''],
            SwiftlyDatabases::parse('mysql://u@db/stats'),
        );
        self::assertSame(
            ['host' => 'localhost', 'port' => 3310, 'database' => 'x', 'user' => 'u', 'password' => 'p'],
            SwiftlyDatabases::parse(['database' => 'x', 'user' => 'u', 'pass' => 'p', 'port' => 3310]),
        );
        self::assertNull(SwiftlyDatabases::parse('postgresql://u:p@db:5432/x'));
        self::assertNull(SwiftlyDatabases::parse(['driver' => 'sqlite', 'database' => 'x']));
    }

    public function test_unrecognised_layout_is_null(): void
    {
        self::assertNull($this->scan(['/server.jar' => 'x', '/world/level.dat' => 'x']));
    }

    /**
     * @param array<string, string> $tree path => contents
     * @param list<callable(ServerFiles): list<array<string, mixed>>> $detectors
     * @return array<string, mixed>|null
     */
    private function scan(array $tree, array $detectors = []): ?array
    {
        $list = static function (string $dir) use ($tree): array {
            $prefix = rtrim($dir, '/') . '/';
            $items = [];
            foreach (array_keys($tree) as $path) {
                if (!str_starts_with($path, $prefix)) {
                    continue;
                }
                $rest = substr($path, strlen($prefix));
                $name = explode('/', $rest)[0];
                $items[$name] = ['name' => $name, 'is_file' => !str_contains($rest, '/')];
            }
            if ($items === []) {
                throw new \RuntimeException('not found');
            }

            return array_values($items);
        };

        $read = static fn(string $path): string => $tree[$path] ?? throw new \RuntimeException('not found');

        // What a module registers through dbservice()->registerIntegration().
        $plugins = IntegrationCatalog::catalog([
            'LR' => [
                'label' => 'Levels Ranks',
                'games' => ['730'],
                'sections' => ['levels_ranks', 'lvl_ranks', 'k4-levelranks'],
                'extras' => 'lr_table',
            ],
        ]);

        return ( new ServerFootprintScanner($detectors, $plugins) )->scan(new ServerFiles($list(...), $read));
    }
}
