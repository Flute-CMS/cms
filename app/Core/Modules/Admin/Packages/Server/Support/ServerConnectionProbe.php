<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;

final class ServerConnectionProbe
{
    /** Server setting with the last RCON login: `ok` or `fail`; absent while untested or without a password. */
    public const RCON_CHECK = 'rcon_check';

    /**
     * @param array<string, mixed> $draft
     * @return array{checks: list<array{label: string, status: string, detail: ?string}>, status: array<string, mixed>}
     */
    public function run(array $draft): array
    {
        $server = $this->transientServer($draft);
        $address = $server->ip . ':' . $server->port;
        $queryService = app(ServerQueryService::class);
        $checks = [];
        $status = ['online' => false];

        if (!$queryService->hasDriver($server->mod)) {
            $checks[] = [
                'label' => 'admin-server.add.test.query',
                'status' => 'warn',
                'detail' => __('admin-server.add.test.no_driver', ['%game%' => ServerGames::name($server->mod)]),
            ];
        } else {
            $result = $queryService->queryRaw(
                $server->ip,
                (int) $server->port,
                $server->mod,
                3,
                $server->getSettings(),
            );

            if ($result->online) {
                $status = [
                    'online' => true,
                    'hostname' => (string) $result->hostname,
                    'players' => $result->players,
                    'maxPlayers' => $result->maxPlayers,
                    'map' => (string) $result->map,
                ];
                $checks[] = [
                    'label' => 'admin-server.add.test.query',
                    'status' => 'ok',
                    'detail' => trim(implode(' · ', array_filter([
                        (string) $result->hostname,
                        (string) $result->map,
                        __('admin-server.add.test.players', [
                            '%players%' => $result->players,
                            '%max%' => $result->maxPlayers,
                        ]),
                        ...array_map(static fn(string $note): string => __('admin-server.query_notes.'
                        . $note), GameCatalog::answerNotes($server->mod)),
                    ]))),
                ];
            } else {
                $unsupported = $result->error === QueryResult::ERROR_UNSUPPORTED;
                $checks[] = [
                    'label' => $unsupported ? 'admin-server.add.test.query' : 'admin-server.add.test.query_failed',
                    'status' => $unsupported ? 'warn' : 'fail',
                    'detail' => self::failure($server, $result),
                ];
            }
        }

        $rcon = $this->rconCheck($server, $address);
        $checks[] = $rcon;
        $status['rcon'] = $rcon['status'];

        return ['checks' => $checks, 'status' => $status];
    }

    /**
     * Logs in with the saved password and keeps the verdict on the server.
     *
     * @return array{label: string, status: string, detail: ?string}
     */
    public function checkRcon(Server $server): array
    {
        $check = $this->rconCheck($server, $server->ip . ':' . $server->port);
        self::remember($server, $check['status']);

        return $check;
    }

    public static function remember(Server $server, string $status): void
    {
        $settings = $server->getSettings();
        unset($settings[self::RCON_CHECK]);
        if (in_array($status, ['ok', 'fail'], true)) {
            $settings[self::RCON_CHECK] = $status;
        }
        $server->setSettings($settings);
        $server->save(false);
    }

    public static function failure(Server $server, QueryResult $result): string
    {
        $queryPort = GameCatalog::queryPort((string) $server->mod, (int) $server->port, $server->getSettings());
        $reason = match ($result->error) {
            QueryResult::ERROR_CLOSED,
            QueryResult::ERROR_WRONG_PROTOCOL,
            QueryResult::ERROR_REFUSED,
            QueryResult::ERROR_NEEDS_SETTING,
            QueryResult::ERROR_UNSUPPORTED,
                => $result->error,
            default => 'no_answer',
        };

        $lines = [__('admin-server.add.test.errors.' . $reason, [
            '%address%' => $server->ip . ':' . $queryPort,
            '%game%' => ServerGames::name((string) $server->mod),
            '%message%' => (string) ( $result->additional['message'] ?? '' ),
        ])];

        foreach (GameCatalog::notes((string) $server->mod) as $note) {
            $lines[] = __('admin-server.query_notes.' . $note);
        }

        return implode(' ', $lines);
    }

    /** @return array{label: string, status: string, detail: ?string} */
    private function rconCheck(Server $server, string $address): array
    {
        if (trim((string) $server->rcon) === '') {
            return [
                'label' => 'admin-server.add.test.rcon',
                'status' => 'skip',
                'detail' => __('admin-server.add.test.rcon_skipped'),
            ];
        }

        try {
            $reply = ( new RconClient() )->send($server, $server->mod === 'minecraft' ? 'list' : 'status');
        } catch (\RuntimeException $e) {
            return [
                'label' => 'admin-server.add.test.rcon',
                'status' => 'fail',
                'detail' => __('admin-server.add.test.rcon_failed', ['%error%' => $e->getMessage() ?: $address]),
            ];
        }

        // GoldSource answers a wrong password with text, not an error.
        if (stripos($reply, 'bad rcon') !== false) {
            return [
                'label' => 'admin-server.add.test.rcon',
                'status' => 'fail',
                'detail' => __('admin-server.add.test.rcon_bad_password'),
            ];
        }

        return ['label' => 'admin-server.add.test.rcon', 'status' => 'ok', 'detail' => null];
    }

    /** @param array<string, mixed> $draft */
    private function transientServer(array $draft): Server
    {
        $server = new Server();
        $server->ip = (string) ( $draft['ip'] ?? '' );
        $server->port = (int) ( $draft['port'] ?? 0 );
        $server->mod = (string) ( $draft['mod'] ?? '' );
        $server->rcon = (string) ( $draft['rcon'] ?? '' );
        $server->setSettings(array_filter([
            'query_port' => (string) ( $draft['settings__query_port'] ?? '' ),
            'rcon_port' => (string) ( $draft['settings__rcon_port'] ?? '' ),
            GameCatalog::TOKEN_SETTING => (string) ( $draft['settings__' . GameCatalog::TOKEN_SETTING] ?? '' ),
        ]) + ( is_array($draft['settings'] ?? null) ? $draft['settings'] : [] ));

        return $server;
    }
}
