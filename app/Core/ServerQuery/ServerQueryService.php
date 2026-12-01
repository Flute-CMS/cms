<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\ServerQuery\Drivers\AseQueryDriver;
use Flute\Core\ServerQuery\Drivers\FiveMQueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy1QueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy2QueryDriver;
use Flute\Core\ServerQuery\Drivers\GameSpy3QueryDriver;
use Flute\Core\ServerQuery\Drivers\MinecraftBedrockQueryDriver;
use Flute\Core\ServerQuery\Drivers\MinecraftJavaQueryDriver;
use Flute\Core\ServerQuery\Drivers\PalworldQueryDriver;
use Flute\Core\ServerQuery\Drivers\Quake3QueryDriver;
use Flute\Core\ServerQuery\Drivers\SampQueryDriver;
use Flute\Core\ServerQuery\Drivers\SatisfactoryQueryDriver;
use Flute\Core\ServerQuery\Drivers\ScpslQueryDriver;
use Flute\Core\ServerQuery\Drivers\TeeworldsQueryDriver;
use Flute\Core\ServerQuery\Drivers\TerrariaQueryDriver;
use Flute\Core\ServerQuery\Drivers\Unreal2QueryDriver;
use Flute\Core\ServerQuery\Drivers\ValveQueryDriver;
use Flute\Core\ServerQuery\Drivers\XashQueryDriver;
use Flute\Core\ServerQuery\Transport\Gather;
use Flute\Core\ServerQuery\Transport\HostLookup;
use InvalidArgumentException;

class ServerQueryService
{
    /** @var array<string, QueryDriverInterface> */
    private array $drivers = [];

    /** @var array<string, class-string<QueryDriverInterface>> */
    private array $driverMap = [];

    private const DEFAULT_TIMEOUT = 3;

    /** Protocols whose drivers wait only on their own UDP/TCP sockets, which a batch can wait on together. */
    private const GATHERED_PROTOCOLS = [
        GameCatalog::VALVE,
        GameCatalog::XASH,
        GameCatalog::MINECRAFT,
        GameCatalog::BEDROCK,
        GameCatalog::GAMESPY1,
        GameCatalog::GAMESPY2,
        GameCatalog::GAMESPY3,
        GameCatalog::ASE,
        GameCatalog::QUAKE3,
        GameCatalog::UNREAL2,
        GameCatalog::TEEWORLDS,
        GameCatalog::SAMP,
    ];

    /** @var array<string, class-string<QueryDriverInterface>> */
    private const PROTOCOL_DRIVERS = [
        GameCatalog::VALVE => ValveQueryDriver::class,
        GameCatalog::XASH => XashQueryDriver::class,
        GameCatalog::MINECRAFT => MinecraftJavaQueryDriver::class,
        GameCatalog::BEDROCK => MinecraftBedrockQueryDriver::class,
        GameCatalog::GAMESPY1 => GameSpy1QueryDriver::class,
        GameCatalog::GAMESPY2 => GameSpy2QueryDriver::class,
        GameCatalog::GAMESPY3 => GameSpy3QueryDriver::class,
        GameCatalog::ASE => AseQueryDriver::class,
        GameCatalog::QUAKE3 => Quake3QueryDriver::class,
        GameCatalog::UNREAL2 => Unreal2QueryDriver::class,
        GameCatalog::TEEWORLDS => TeeworldsQueryDriver::class,
        GameCatalog::TERRARIA => TerrariaQueryDriver::class,
        GameCatalog::SATISFACTORY => SatisfactoryQueryDriver::class,
        GameCatalog::PALWORLD => PalworldQueryDriver::class,
        GameCatalog::FIVEM => FiveMQueryDriver::class,
        GameCatalog::SAMP => SampQueryDriver::class,
        GameCatalog::SCPSL => ScpslQueryDriver::class,
    ];

    public function query(Server $server, ?int $timeout = null): QueryResult
    {
        $serverObject = (object) $server;
        $serverId = $this->serverId($serverObject);

        // A GameLink heartbeat is fresher than any UDP query and works behind NAT.
        if (( $live = LinkLiveState::queryResult($serverId) ) !== null) {
            return $live;
        }

        return $this->queryRaw(
            (string) $this->serverIp($serverObject),
            $this->serverPort($serverObject),
            $this->serverMod($serverObject),
            $timeout ?? self::DEFAULT_TIMEOUT,
            $this->normalizeSettings($server->getSettings()),
        );
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function queryRaw(string $ip, int $port, string $mod, int $timeout = 3, array $settings = []): QueryResult
    {
        if (!$this->isValidEndpoint($ip, $port, $timeout)) {
            $this->logWarning("Invalid server query endpoint for {$ip}:{$port}");

            return new QueryResult();
        }

        $driver = $this->resolveDriver($mod);

        if ($driver === null) {
            return QueryResult::failed(QueryResult::ERROR_UNSUPPORTED);
        }

        try {
            return $driver->query($ip, $port, $timeout, $this->querySettings($mod, $port, $settings));
        } catch (QueryFailure $e) {
            return $e->toResult();
        } catch (\Throwable $e) {
            $this->logWarning("Server query failed for {$ip}:{$port}: {$e->getMessage()}");

            return QueryResult::failed(QueryResult::ERROR_WRONG_PROTOCOL);
        }
    }

    /**
     * Query multiple servers. Every server a socket driver asks is asked at the same time (Valve in its own
     * gather): host names are looked up first, through the system resolver and outside the window, then every
     * query gets a window as long as a single server's query may take. A server the window cut short is missing: unknown, not down. HTTP and
     * module drivers run one by one; the Steam fallback runs after the gather.
     *
     * @param Server[] $servers
     * @return array<int, QueryResult> keyed by server ID
     */
    public function queryBatch(array $servers, ?int $timeout = null): array
    {
        $timeout ??= self::DEFAULT_TIMEOUT;
        $results = [];
        $pending = [];

        foreach ($servers as $server) {
            $serverObject = (object) $server;
            $serverId = $this->serverId($serverObject);
            $results[$serverId] = null;

            if (( $live = LinkLiveState::queryResult($serverId) ) !== null) {
                $results[$serverId] = $live;
            } elseif ($this->isGathered($serverObject, $timeout)) {
                $pending[$serverId] = [
                    'server' => $server,
                    'ip' => (string) $this->serverIp($serverObject),
                    'port' => $this->serverPort($serverObject),
                    'mod' => $this->serverMod($serverObject),
                    'settings' => $this->normalizeSettings(
                        method_exists($serverObject, 'getSettings') ? $serverObject->getSettings() : [],
                    ),
                ];
            } else {
                $results[$serverId] = $this->query($server, $timeout);
            }
        }

        $endpoints = $this->lookUp(array_column($pending, 'server'));
        $valve = [];
        $tasks = [];

        foreach ($pending as $serverId => ['ip' => $ip, 'port' => $port, 'mod' => $mod, 'settings' => $settings]) {
            $endpoint = $endpoints[$serverId] ?? null;
            if ($endpoint === null) {
                $results[$serverId] = QueryResult::failed(QueryResult::ERROR_CLOSED, "cannot resolve {$ip}");

                continue;
            }

            if (GameCatalog::protocol($mod) === GameCatalog::MINECRAFT) {
                // The handshake carries the name, so the driver gets the address beside it.
                $settings += $endpoint;
            } else {
                $ip = (string) $endpoint['resolved_address'];
            }

            if (GameCatalog::protocol($mod) === GameCatalog::VALVE) {
                $valve[$serverId] = [
                    'ip' => $ip,
                    'port' => $port,
                    'settings' => $this->querySettings($mod, $port, $settings),
                ];
            } else {
                $tasks[$serverId] = fn(): array => [$serverId => $this->queryRaw(
                    $ip,
                    $port,
                    $mod,
                    $timeout,
                    $settings,
                )];
            }
        }

        $driver = new ValveQueryDriver();
        if ($valve !== []) {
            $tasks['valve'] = function () use ($driver, $valve, $timeout): array {
                try {
                    return $driver->askAll($valve, $timeout);
                } catch (\Throwable $e) {
                    $this->logWarning('Valve server query batch failed: ' . $e->getMessage());

                    return array_map(static fn(): QueryResult => new QueryResult(), $valve);
                }
            };
        }

        // A query reads info, players and rules one after another, each up to the timeout.
        $gathered = $tasks === [] ? [] : Gather::run($tasks, self::window($timeout));

        if (isset($gathered['valve'])) {
            $gathered['valve'] = $driver->withSteam($valve, $gathered['valve'], microtime(true) + $timeout);
        }

        foreach ($gathered as $part) {
            foreach ($part as $id => $result) {
                $results[(int) $id] = $result;
            }
        }

        return array_filter($results);
    }

    /**
     * Seconds queryBatch() may take for socket servers once their names are looked up: the window, then Steam calls
     * started within the timeout, the last of which may run a whole call past it.
     */
    public static function batchSeconds(int $timeout): int
    {
        $steamCall = OutboundHttp::global()->budget('steam')[1];

        return (int) ceil(self::window($timeout) + $timeout + $steamCall);
    }

    private static function window(int $timeout): float
    {
        return $timeout * 3;
    }

    /**
     * Looks up the host names of these servers, one after another, through the system resolver; the answers are
     * remembered for a few minutes, so a later batch finds them at once.
     *
     * @param array<array-key, Server|object> $servers
     * @return array<int, ?array<string, int|string>> keyed by server ID: resolved_address, plus srv_host and srv_port
     *     for a Minecraft SRV record; null when the name does not resolve
     */
    public function lookUp(array $servers): array
    {
        $hosts = new HostLookup();
        $endpoints = [];

        foreach ($servers as $server) {
            $server = (object) $server;
            $host = (string) $this->serverIp($server);

            try {
                $srv = GameCatalog::protocol($this->serverMod($server)) === GameCatalog::MINECRAFT
                    ? MinecraftJavaQueryDriver::srvName($host, $this->serverPort($server))
                    : null;
                $target = $srv === null ? null : $hosts->srv($srv);
                $address = $hosts->address($target[0] ?? $host);
            } catch (\Throwable $e) {
                $this->logWarning("Server address lookup failed for {$host}: {$e->getMessage()}");
                $target = $address = null;
            }

            $endpoints[$this->serverId($server)] = match (true) {
                $address === null => null,
                $target === null => ['resolved_address' => $address],
                default => ['resolved_address' => $address, 'srv_host' => $target[0], 'srv_port' => $target[1]],
            };
        }

        return $endpoints;
    }

    /** Whether queryBatch() asks this server together with the others rather than on its own. */
    public function isGathered(object $server, int $timeout): bool
    {
        $mod = $this->serverMod($server);

        return (
            !isset($this->driverMap[$mod])
            && in_array(GameCatalog::protocol($mod), self::GATHERED_PROTOCOLS, true)
            && $this->isValidEndpoint($this->serverIp($server), $this->serverPort($server), $timeout)
        );
    }

    public function registerDriver(string $mod, string $driverClass): void
    {
        if (!is_subclass_of($driverClass, QueryDriverInterface::class)) {
            throw new InvalidArgumentException('Server query driver must implement QueryDriverInterface.');
        }

        $this->driverMap[$mod] = $driverClass;

        unset($this->drivers[$driverClass]);
    }

    /** False for games the catalogue lists without a query protocol, and for unknown keys none registered. */
    public function hasDriver(string $mod): bool
    {
        return (
            isset($this->driverMap[$mod])
            || isset(self::PROTOCOL_DRIVERS[GameCatalog::protocol($mod)]) && GameCatalog::has($mod)
        );
    }

    /** @return list<string> */
    public function getSupportedMods(): array
    {
        return array_values(array_unique(array_merge(GameCatalog::keys(), array_keys($this->driverMap))));
    }

    private function resolveDriver(string $mod): ?QueryDriverInterface
    {
        $driverClass = $this->driverMap[$mod] ?? self::PROTOCOL_DRIVERS[GameCatalog::protocol($mod)] ?? null;

        if ($driverClass === null) {
            return null;
        }

        return $this->drivers[$driverClass] ??= new $driverClass();
    }

    /**
     * The catalogue's per-game query facts travel to the driver as settings: drivers know protocols, not games.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function querySettings(string $mod, int $port, array $settings): array
    {
        if (!GameCatalog::has($mod)) {
            return $settings;
        }

        $queryPort = GameCatalog::queryPort($mod, $port, $settings);
        if ($queryPort !== $port) {
            $settings['query_port'] = $queryPort;
        }

        $settings['query_rules'] ??= GameCatalog::wantsRules($mod);
        $settings['query_players'] ??= GameCatalog::hasPlayerList($mod);
        $settings['steam_app'] ??= GameCatalog::steamApp($mod);

        return $settings;
    }

    private function logWarning(string $message): void
    {
        if (function_exists('logs')) {
            logs()->warning($message);
        }
    }

    private function isValidEndpoint(?string $ip, int $port, int $timeout): bool
    {
        return $ip !== null && trim($ip) !== '' && $port >= 1 && $port <= 65535 && $timeout >= 1;
    }

    private function serverId(object $server): int
    {
        return isset($server->id) ? (int) $server->id : 0;
    }

    private function serverIp(object $server): ?string
    {
        return isset($server->ip) && is_scalar($server->ip) ? (string) $server->ip : null;
    }

    private function serverPort(object $server): int
    {
        return isset($server->port) ? (int) $server->port : 0;
    }

    private function serverMod(object $server): string
    {
        return isset($server->mod) && is_scalar($server->mod) ? (string) $server->mod : '';
    }

    /**
     * @return array<string,mixed>
     */
    private function normalizeSettings(mixed $settings): array
    {
        if (!is_array($settings)) {
            return [];
        }

        $normalized = [];
        foreach ($settings as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }
}
