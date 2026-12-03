<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;

final class ServerAuditor
{
    public function rconCommand(Server $server, string $command, bool $ok, ?string $detail = null): void
    {
        [$command, $detail] = self::loggable($command, $detail);

        ( new AdminAuditRecorder() )->record(
            $ok ? 'admin.server.rcon_sent' : 'admin.server.rcon_failed',
            'server',
            $server->id,
            ['server' => $server->name, 'command' => $command, 'detail' => $detail],
        );
    }

    /**
     * A command named after a secret keeps only its name, and its reply is dropped: `rcon_password` alone prints the value.
     *
     * @return array{0: string, 1: ?string} command, detail
     */
    public static function loggable(string $command, ?string $detail): array
    {
        $command = trim($command);
        $name = (string) ( preg_split('/\s+/', $command, 2)[0] ?? '' );

        if (preg_match('/pass|token|secret|key|auth|login|setup|account/i', $name) === 1) {
            return [$name === $command ? $name : $name . ' ***', null];
        }

        return [mb_substr($command, 0, 500, 'UTF-8'), $detail !== null ? mb_substr($detail, 0, 500, 'UTF-8') : null];
    }

    public function saved(Server $server, string $action): void
    {
        $this->record($action, $server);
    }

    public function deleted(Server $server): void
    {
        $this->record('admin.server.deleted', $server);
    }

    public function toggled(Server $server): void
    {
        $this->record('admin.server.toggled', $server, ['enabled' => $server->enabled]);
    }

    public function dbConnection(string $action, DatabaseConnection $connection, Server $server): void
    {
        ( new AdminAuditRecorder() )->record($action, 'db_connection', $connection->id, [
            'server_id' => $server->id,
            'server' => $server->name,
            'integration' => $connection->integration,
            'dbname' => $connection->dbname,
        ]);
    }

    /**
     * @param array<string,mixed> $extra
     */
    private function record(string $action, Server $server, array $extra = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'server', $server->id, [
            'server' => $server->name,
            'ip' => $server->ip ?? null,
            'port' => $server->port ?? null,
        ] + $extra);
    }
}
