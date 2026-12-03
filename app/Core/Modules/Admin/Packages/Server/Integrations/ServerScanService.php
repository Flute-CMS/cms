<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations;

use Flute\Admin\Packages\Server\Services\PanelClientService;
use Flute\Admin\Packages\Server\Services\PanelFileService;
use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Services\DatabaseService;

/**
 * Auto-scan of a panel-linked server, cached so apply() never re-reads the panel and credentials never reach the browser.
 * apply() saves the ticked DB integrations and sends the GameLink setup command through the panel console.
 */
final class ServerScanService
{
    private const CACHE_TTL = 900;

    /** A server heard from within this window counts as already linked. */
    private const LINKED_WITHIN = 86400;

    /** @return array{root: ?string, suggestions: list<array<string, mixed>>, plugins: array<string, list<string>>, link: ?array{plugin: string, command: string}, rcon: ?string, rcon_password?: ?string, error: ?string} */
    public function scan(Server $server): array
    {
        $connection = $this->panelConnection($server);
        $identifier = (string) $server->panel_identifier;

        if ($connection === null || $identifier === '' || !self::supports($connection)) {
            return $this->empty(__('admin-server.panel.errors.not_linked'));
        }

        $panelFiles = app(PanelFileService::class);

        // One loud call first: a bad key or an unreachable panel is an error to
        // show, while a missing directory later on just means "not installed".
        try {
            $panelFiles->list($connection, $identifier, '/');
        } catch (\RuntimeException $e) {
            return $this->empty($e->getMessage());
        }

        $files = ServerFiles::panel($panelFiles, $connection, $identifier);
        $found = ( new ServerFootprintScanner(IntegrationCatalog::detectors()) )->scan($files);

        if ($found === null) {
            return $this->empty(__('admin-server.scan.errors.no_known_layout'));
        }

        $rcon =
            $found['root'] !== null && trim((string) ( $server->rcon ?? '' )) === ''
                ? $this->findRcon($files, $connection, $found['root'], $server)
                : null;
        $result = $found + ['rcon' => $rcon === null ? null : 'found', 'rcon_password' => $rcon, 'error' => null];

        cache()->set($this->cacheKey($server->id), $result, self::CACHE_TTL);

        return $result;
    }

    /** Only the Pterodactyl client API (Pelican included) lets PanelFileService read server files. */
    public static function supports(PanelConnection $connection): bool
    {
        return in_array($connection->type, [PanelConnection::TYPE_PTERODACTYL, PanelConnection::TYPE_PELICAN], true);
    }

    /** @return array<string, mixed>|null */
    public function cached(int $serverId): ?array
    {
        $cached = cache()->get($this->cacheKey($serverId));

        return is_array($cached) ? $cached : null;
    }

    /** True when the server already talks to the site over GameLink. */
    public function isLinked(Server $server): bool
    {
        return (
            app(ServerConnectTokenService::class)->hasToken($server)
            && $server->lastSeenAt !== null
            && $server->lastSeenAt->getTimestamp() > ( time() - self::LINKED_WITHIN )
        );
    }

    /**
     * @param list<string> $keys suggestion keys picked by the admin ('link' = connect GameLink, 'rcon' = save the found RCON password)
     * @return array{applied: int, skipped: int, link: ?string, rcon: bool} link: sent|failed|null
     */
    public function apply(Server $server, array $keys): array
    {
        $scan = $this->cached($server->id);
        $suggestions = is_array($scan['suggestions'] ?? null) ? $scan['suggestions'] : [];

        $applied = 0;
        $skipped = 0;

        foreach ($suggestions as $suggestion) {
            if (!in_array((string) ( $suggestion['key'] ?? '' ), $keys, true)) {
                continue;
            }

            if ($this->existingConnection($server, (string) $suggestion['integration']) !== null) {
                $skipped++;

                continue;
            }

            $connection = new DatabaseConnection();
            $connection->integration = (string) $suggestion['integration'];
            $connection->dbname = (string) $suggestion['database'];
            $connection->server = $server;
            $connection->additional = array_merge(
                [
                    'driver' => 'mysql',
                    'host' => (string) $suggestion['host'],
                    'port' => (int) $suggestion['port'],
                    'user' => (string) $suggestion['user'],
                    'password' => (string) $suggestion['password'],
                ],
                is_array($suggestion['extras'] ?? null) ? $suggestion['extras'] : [],
            );
            $connection->save();

            $applied++;
        }

        DatabaseService::flushModesCache();

        $link = null;
        if (in_array('link', $keys, true) && is_array($scan['link'] ?? null) && !$this->isLinked($server)) {
            $link = $this->connectLink($server, (string) $scan['link']['command']);
        }

        $rcon = false;
        $found = is_string($scan['rcon_password'] ?? null) ? $scan['rcon_password'] : '';
        if (in_array('rcon', $keys, true) && $found !== '' && trim((string) ( $server->rcon ?? '' )) === '') {
            $server->rcon = $found;
            $server->save();
            $rcon = true;
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'link' => $link, 'rcon' => $rcon];
    }

    public function existingConnection(Server $server, string $integration): ?DatabaseConnection
    {
        return DatabaseConnection::query()
            ->where('integration', $integration)
            ->where('server_id', $server->id)
            ->fetchOne();
    }

    /**
     * Issues a fresh link token and hands it to the plugin via its setup command; the token stays server-side.
     */
    private function connectLink(Server $server, string $setupCommand): string
    {
        $connection = $this->panelConnection($server);
        if ($connection === null) {
            return 'failed';
        }

        // Mint first, store only after the panel accepted the command: a failed
        // send must not kill the token a working plugin is already using.
        $tokens = app(ServerConnectTokenService::class);
        $token = $tokens->mint();
        // Source and GoldSrc consoles take an unquoted `//` for a comment; Minecraft keeps quotes as part of the argument.
        $site = rtrim((string) url('/'), '/');
        $command =
            $setupCommand . ' ' . ( $setupCommand === 'flutelink setup' ? $site : '"' . $site . '"' ) . ' ' . $token;

        try {
            app(PanelProviderRegistry::class)
                ->for($connection)
                ->sendCommand($connection, (string) $server->panel_identifier, $command);
        } catch (\RuntimeException) {
            return 'failed';
        }

        $tokens->activate($server, $token);

        return 'sent';
    }

    private function panelConnection(Server $server): ?PanelConnection
    {
        $id = (int) ( $server->panel_connection_id ?? 0 );
        $connection = $id > 0 ? PanelConnection::findByPK($id) : null;

        return $connection !== null && $connection->enabled ? $connection : null;
    }

    private function findRcon(
        ServerFiles $files,
        PanelConnection $connection,
        string $root,
        Server $server,
    ): ?string {
        $cfgDir = str_replace('/addons', '/cfg', $root);

        $startup = [];
        try {
            $startup = app(PanelClientService::class)->startupVariables(
                $connection,
                (string) $server->panel_identifier,
            );
        } catch (\Throwable $e) {
            logs()->warning($e);
        }

        $password = null;
        foreach ($startup as $name => $value) {
            $upper = strtoupper($name);
            if (str_contains($upper, 'RCON') && str_contains($upper, 'PASS') && trim($value) !== '') {
                $password = trim($value);

                break;
            }
        }

        $candidates = [$cfgDir . '/server.cfg', $cfgDir . '/autoexec.cfg'];
        $customCfg = trim((string) ( $startup['SERVERCFG'] ?? '' ));
        if ($customCfg !== '' && preg_match('/^[\w.-]+$/', $customCfg)) {
            array_unshift($candidates, $cfgDir . '/' . $customCfg);
        }

        foreach ($password === null ? $candidates : [] as $path) {
            $raw = $files->read($path);
            if ($raw !== null && preg_match('/^\s*rcon_password\s+"?([^"\r\n]+)"?/mi', $raw, $m)) {
                $candidate = trim($m[1]);
                if ($candidate !== '' && stripos($candidate, 'change') !== 0) {
                    $password = $candidate;

                    break;
                }
            }
        }

        return $password;
    }

    /** @return array{root: ?string, suggestions: list<array<string, mixed>>, plugins: array<string, list<string>>, link: null, rcon: null, error: string} */
    private function empty(string $error): array
    {
        return [
            'root' => null,
            'suggestions' => [],
            'plugins' => [],
            'link' => null,
            'rcon' => null,
            'error' => $error,
        ];
    }

    private function cacheKey(int $serverId): string
    {
        return 'admin.server.scan.' . $serverId;
    }
}
