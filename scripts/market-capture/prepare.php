<?php

// Runs from stand.sh with the stand's environment: turns on the module a capture shoots and stores the settings named
// in its capture.json ({"config": {"name.key": value}}), so a shot never depends on what the dev site has on. With
// `cache`, after the stand's cache is cleared, it stores the entries of "cache": {"key": value} for six hours, standing
// in for answers of outside services the stand cannot reach, and a plugin heartbeat for each server of servers.json and
// of "servers": {"<server name>": {...}} in capture.json, with a week of hourly online history ending at that count:
// the stand's servers sit on documentation addresses that never answer a query. The scheduled tasks named in "tasks"
// run then too, since the stand has no cron, and then market/seed.php for state SQL cannot reach (caches, files).

declare(strict_types = 1);

use Cycle\Database\Injection\Parameter;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
define('FLUTE_START', microtime(true));
define('BASE_PATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
define('FLUTE_IONCUBE_AVAILABLE', false);
define('FLUTE_WORKER', false);
require BASE_PATH . 'vendor/autoload.php';
require BASE_PATH . 'bootstrap/app.php';

$market = realpath($argv[1] ?? '')
?: throw new RuntimeException('usage: php scripts/market-capture/prepare.php <market dir>');
$plan = json_decode((string) file_get_contents($market . '/capture.json'), true, flags: JSON_THROW_ON_ERROR);
$key = basename(dirname($market));

if (( $argv[2] ?? '' ) === 'cache') {
    foreach ($plan['cache'] ?? [] as $name => $value) {
        cache()->set($name, $value, 6 * 3600);
    }
    $servers = json_decode((string) file_get_contents(__DIR__ . '/servers.json'), true, flags: JSON_THROW_ON_ERROR);
    // A module's seed adds servers of its own, so its capture.json names them rather than knowing their ids.
    foreach ($plan['servers'] ?? [] as $name => $server) {
        $id = db()
            ->select('id')
            ->from('servers')
            ->where('name', $name)
            ->fetchAll()[0]['id'] ?? throw new RuntimeException("{$key}: no server {$name}");
        $servers[$id] = $server;
        db()->update('servers', ['enabled' => true], ['id' => $id])->run();
    }
    heartbeats($servers);
    foreach ($plan['tasks'] ?? [] as $name) {
        ( app(TaskScheduler::class)->get($name) ?? throw new RuntimeException("{$key}: no task {$name}") )->invoke();
    }
    if (is_file($market . '/seed.php')) {
        require $market . '/seed.php';
    }
    echo "{$key}: cache stored\n";
    exit(0);
}

if (basename(dirname($market, 2)) === 'Modules') {
    $manager = app(ModuleManager::class);
    // stand.sh switches some modules off behind the cached module list.
    $manager->refreshModules(false);
    if ($manager->getModule($key)->status === ModuleManager::NOTINSTALLED) {
        app(ModuleActions::class)->installModule($manager->getModule($key), $manager)
            ?: throw new RuntimeException("{$key}: install failed");
        $manager->refreshModules(false);
    }
    if ($manager->getModule($key)->status !== ModuleManager::ACTIVE) {
        app(ModuleActions::class)->activateModule($manager->getModule($key), $manager)
            ?: throw new RuntimeException("{$key}: activate failed");
    }
}

// Servers a module's seed adds stay out of other modules' shots; the cache step turns the shot module's own back on.
$seeded = [];
foreach (glob(BASE_PATH . 'app/{Modules,Themes}/*/market/capture.json', GLOB_BRACE) ?: [] as $file) {
    $other = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    array_push($seeded, ...array_map(strval(...), array_keys($other['servers'] ?? [])));
}
$seeded = array_values(array_diff($seeded, array_keys($plan['servers'] ?? [])));
if ($seeded !== []) {
    db()->update('servers', ['enabled' => false])->where('name', 'IN', new Parameter($seeded))->run();
}

foreach ($plan['config'] ?? [] as $name => $value) {
    config()->set($name, $value);
}
config()->save();
echo "{$key}: on\n";

/**
 * Fills each server with sample players: those with an account of the server's kind first, then names alone.
 *
 * @param array<string, array{identity: string, players: int, max: int, map: string}> $servers
 */
function heartbeats(array $servers): void
{
    $pool = [];
    $names = [];
    foreach (db()
        ->select('p.name', 'i.type', 'i.external_ref')
        ->from('players AS p')
        ->innerJoin('player_identities', 'i')
        ->on('i.player_id', 'p.id')
        ->where('p.name', '!=', 'Денис')
        ->orderBy('p.id')
        ->fetchAll() as $row) {
        $pool[$row['type']][] = [
            'name' => $row['name'],
            'identity' => ['type' => $row['type'], 'value' => $row['external_ref']],
        ];
        $names[$row['name']] = true;
    }
    $spare = array_map(static fn(string $name): array => ['name' => $name], array_keys($names));
    // Mixed by name, so a server does not list a run of ids that a rename gave the same ending.
    foreach ($pool as &$people) {
        usort($people, static fn(array $a, array $b): int => crc32($a['name']) <=> crc32($b['name']));
    }
    unset($people);
    $used = [];
    $actions = app(GameActions::class)->registered();

    foreach ($servers as $id => $server) {
        mt_srand((int) $id);
        $players = [];
        $here = [];
        $people = [...( $pool[$server['identity']] ?? [] ), ...$spare];
        // Names stay unique across servers while they last; a server filled after them reuses names of others.
        foreach ([...$people, ...$people] as $i => $person) {
            if (count($players) === $server['players']) {
                break;
            }
            if (isset($here[$person['name']]) || $i < count($people) && isset($used[$person['name']])) {
                continue;
            }
            $used[$person['name']] = $here[$person['name']] = true;
            $kills = mt_rand(0, 32);
            $players[] = $person
            + [
                'ping' => mt_rand(12, 85),
                'stats' => [
                    'team' => $server['identity'] === 'steam' ? 2 + ( count($players) % 2 ) : null,
                    'kills' => $kills,
                    'deaths' => mt_rand(2, 28),
                    'headshots' => mt_rand(0, $kills),
                    'score' => ( $kills * 2 ) + mt_rand(0, 12),
                    'connected_seconds' => mt_rand(120, 9000),
                ],
            ];
        }
        history((int) $id, count($players), $server['max']);
        LinkLiveState::put((int) $id, [
            'at' => time(),
            'interval' => 7200,
            'players' => $players,
            'max_players' => $server['max'],
            'metrics' => ['map' => $server['map']],
            // A plugin heard from is held to the actions it lists; the stand's sample one takes them all.
            'platform' => ['actions' => [...array_column(GameAction::cases(), 'value'), ...array_keys($actions)]],
        ]);
    }
    echo 'servers: ' . count($servers) . " heartbeats stored\n";
}

/** An evening peak, a quiet night, a little noise, bending over the last hours to the count the heartbeat tells. */
function history(int $id, int $now, int $max): void
{
    $hour = time() - ( time() % 3600 );
    db()->delete('server_online_hours', [
        'server_id' => $id,
        'hour_start' => ['>=' => gmdate('Y-m-d H:i:s', $hour - ( 8 * 86400 ))],
    ])->run();
    $insert = db()->insert('server_online_hours')->columns('server_id', 'hour_start', 'peak', 'total', 'samples');
    $curve = static fn(int $at): float => 0.5 + ( 0.38 * cos(deg2rad(( (int) date('G', $at) - 20 ) * 15)) );
    for ($back = 167; $back >= 0; $back--) {
        $at = $hour - ( $back * 3600 );
        $level = ( $max * $curve($at) ) + ( ( $now - ( $max * $curve($hour) ) ) * exp(-$back / 5) );
        $players = $back === 0 ? $now : max(1, min($max, (int) round($level) + mt_rand(-2, 2)));
        $insert->values([$id, gmdate('Y-m-d H:i:s', $at), min($max, $players + mt_rand(0, 2)), $players * 12, 12]);
    }
    $insert->run();
}
