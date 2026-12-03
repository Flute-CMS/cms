<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns;

use Cycle\Database\Injection\Parameter;
use Exception;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;

trait ResolvesLegacyConnections
{
    private static array $modesCache = [];

    /** @var array<int, array<string, DatabaseConnection>> per request; writers clear it through flushModesCache() */
    private static array $connectionsCache = [];

    /**
     * @deprecated Use {@see integration()}['servers']. Kept for BC.
     *
     * @param string|array<string> $integration
     * @return array<int, Server> distinct servers, keyed numerically
     */
    public function serversWith(string|array $integration): array
    {
        $keys = is_array($integration) ? $integration : [$integration];

        $connections = DatabaseConnection::query()
            ->load('server')
            ->where('integration', 'IN', new Parameter($keys))
            ->fetchAll();

        $servers = [];
        foreach ($connections as $connection) {
            if ($connection->server !== null) {
                $servers[$connection->server->id] = $connection->server;
            }
        }

        return array_values($servers);
    }

    /** @return array<string, DatabaseConnection> keyed by integration */
    public function connectionsOf(int $serverId): array
    {
        // A long-running console process (queue, bots) must see connections added since: no memory there.
        if (is_cli()) {
            self::$connectionsCache = [];
        }
        if (isset(self::$connectionsCache[$serverId])) {
            return self::$connectionsCache[$serverId];
        }

        // A page that lists servers asks per server: the other servers this request loaded come along in the same read.
        $ids = [$serverId];
        foreach (self::loadedServerIds() as $id) {
            if (!isset(self::$connectionsCache[$id])) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));

        foreach ($ids as $id) {
            self::$connectionsCache[$id] = [];
        }
        foreach (DatabaseConnection::query()
            ->where('server_id', 'IN', new Parameter($ids))
            ->load('server')
            ->fetchAll() as $connection) {
            if ($connection->server !== null) {
                self::$connectionsCache[$connection->server->id][$connection->integration] = $connection;
            }
        }

        return self::$connectionsCache[$serverId];
    }

    /** @return list<int> */
    private static function loadedServerIds(): array
    {
        $ids = [];
        try {
            $heap = orm()->getHeap();
            if ($heap instanceof \IteratorAggregate) {
                foreach ($heap as $entity) {
                    if ($entity instanceof Server && isset($entity->id)) {
                        $ids[] = $entity->id;
                    }
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $ids;
    }

    /**
     * @deprecated Use {@see integration()} / {@see getIntegrations()}.
     *
     * @param string|array<string> $integration
     * @return array<int, array<string, mixed>>
     */
    public function getServerModes(string|array $integration): array
    {
        $modes = $this->fetchModes($integration);

        return $this->formatModes($modes, true);
    }

    /**
     * @deprecated Use {@see integration()}['servers'] / {@see serversWith()}.
     *
     * @param string|array<string> $integration
     * @return array<int, array<string, mixed>>
     */
    public function getServersByMode(string|array $integration): array
    {
        $modes = $this->fetchModes($integration);

        return $this->formatModes($modes, false);
    }

    /**
     * @deprecated Internal resolver — prefer {@see open()}.
     *
     * @throws Exception
     */
    public function getServerMode(string $integration, int $serverId): DatabaseConnection
    {
        $mode = DatabaseConnection::query()
            ->with('server', ['where' => ['id' => $serverId]])
            ->where('integration', $integration)
            ->fetchOne();

        if (!$this->isValidMode($mode)) {
            $name = $mode->dbname ?? '(unknown)';
            $server = $mode->server->name ?? '(unknown)';
            throw new Exception("Database mode '{$name}' or server '{$server}' does not exist.");
        }

        return $mode;
    }

    /**
     * @deprecated Use {@see integration()} / {@see open()}.
     *
     * @param string|array<string> $integration
     * @throws Exception
     * @return array<string, mixed>
     */
    public function getPrimaryConnection(string|array $integration = []): array
    {
        $databaseConnection = DatabaseConnection::query()->with('server');

        if (is_array($integration)) {
            $databaseConnection->where('integration', 'IN', new Parameter($integration));
        } else {
            $databaseConnection->where('integration', $integration);
        }

        $databaseConnection = $databaseConnection->fetchOne();

        if (!$databaseConnection) {
            throw new Exception('No DatabaseConnection entries found for the specified mods.');
        }

        if (!$databaseConnection->server) {
            throw new Exception('No server associated with the primary DatabaseConnection.');
        }

        return [
            'server' => $databaseConnection->server,
            'connection' => $databaseConnection,
        ];
    }

    /**
     * @deprecated Use {@see open()} / $server->dbConnections().
     *
     * @param string|array<string> $integration
     * @throws Exception
     * @return array<string, mixed>|null
     */
    public function getConnectionInfoByServerId(int $serverId, string|array $integration): ?array
    {
        $keys = is_array($integration) ? $integration : [$integration];

        $connection = DatabaseConnection::query()
            ->with('server', ['where' => ['id' => $serverId]])
            ->where('integration', 'IN', new Parameter($keys))
            ->fetchOne();

        if ($connection && $this->isValidMode($connection)) {
            return [
                'server' => $connection->server,
                'connection' => $connection,
            ];
        }

        return null;
    }

    /**
     * @deprecated Use {@see integration()}['servers'][0] / {@see serversWith()}.
     */
    public function findFirstServerByMode(string $integration): ?Server
    {
        $databaseConnection = DatabaseConnection::query()
            ->where('integration', $integration)
            ->with('server')
            ->fetchOne();

        return $databaseConnection->server ?? null;
    }

    /**
     * Fetches connections by integration key(s).
     *
     * @param string|array<string> $criteria
     * @return array<int, DatabaseConnection>
     */
    private function fetchModes(string|array $criteria): array
    {
        $keys = is_array($criteria) ? $criteria : [$criteria];
        sort($keys);

        $cacheKey = implode('|', $keys);
        if (isset(self::$modesCache[$cacheKey])) {
            return self::$modesCache[$cacheKey];
        }

        $query = DatabaseConnection::query()->load('server');
        if ($keys) {
            $query->where('integration', 'IN', new Parameter($keys));
        }

        return self::$modesCache[$cacheKey] = $query->fetchAll();
    }

    /**
     * @param array<int, DatabaseConnection> $modes
     * @return array<int, array<string, mixed>>
     */
    private function formatModes(array $modes, bool $includeAdditionalInfo = true): array
    {
        $result = [];

        foreach ($modes as $mode) {
            if (!$this->isValidMode($mode)) {
                continue;
            }

            $serverData = [
                'server' => $mode->server,
                'dbname' => $mode->dbname,
            ];

            if ($includeAdditionalInfo) {
                // Legacy array shape kept the 'mod' key — now sourced from `integration`.
                $serverData['mod'] = $mode->integration;
                $serverData['integration'] = $mode->integration;
                $serverData['additional'] = $mode->getAdditional();
            }

            $result[$includeAdditionalInfo ? $mode->server->id : count($result)] = $serverData;
        }

        return $result;
    }
}
