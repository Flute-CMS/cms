<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryResult;

final class RecordingServerQueryDriver implements QueryDriverInterface
{
    /** @var array{ip: string, port: int, timeout: int, settings: array<string, mixed>}|null */
    public static ?array $lastQuery = null;

    public static int $queryCalls = 0;

    /** @var (\Closure(int $port): void)|null runs inside each query */
    public static ?\Closure $during = null;

    public static function reset(): void
    {
        self::$lastQuery = null;
        self::$queryCalls = 0;
        self::$during = null;
    }

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        self::$queryCalls++;
        if (self::$during !== null) {
            ( self::$during )($port);
        }
        self::$lastQuery = [
            'ip' => $ip,
            'port' => $port,
            'timeout' => $timeout,
            'settings' => $settings,
        ];

        $result = new QueryResult();
        $result->online = true;
        $result->players = 12;
        $result->maxPlayers = 32;
        $result->hostname = "custom on {$ip}:{$port}";

        return $result;
    }
}
