<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\Database\Entities\Server;
use RuntimeException;
use xPaw\SourceQuery\SourceQuery;

/**
 * Source/GoldSource RCON over the native protocol; the mod driver exposes none, so one connection per call.
 */
final class RconClient
{
    /** Connection + command timeout, seconds. */
    private const TIMEOUT = 3;

    /**
     * GoldSource engine mods (HL1 family); everything else is Source.
     * @var list<string>
     */
    private const GOLDSOURCE_MODS = ['10', 'all_hl_games_mods', 'xash3d'];

    /**
     * @throws RuntimeException when rcon is not configured or the exchange fails
     *                          (connection refused, bad password, timeout, ...).
     */
    public function send(Server $server, string $command): string
    {
        $command = trim($command);

        if ($command === '') {
            throw new RuntimeException(__('admin-server.rcon.empty_command'));
        }

        $password = (string) ( $server->rcon ?? '' );
        if (trim($password) === '') {
            throw new RuntimeException(__('admin-server.rcon.no_rcon'));
        }

        $engine = in_array($server->mod, self::GOLDSOURCE_MODS, true) ? SourceQuery::GOLDSOURCE : SourceQuery::SOURCE;

        $query = new SourceQuery();

        try {
            // A separate RCON port (Minecraft 25575, some hosts) is a server setting.
            $port = (int) ( $server->getSetting('rcon_port') ?: $server->port );
            $query->Connect($server->ip, $port, self::TIMEOUT, $engine);
            $query->SetRconPassword($password);

            return $query->Rcon($command);
        } catch (\Throwable $e) {
            throw new RuntimeException($e->getMessage(), (int) $e->getCode(), $e);
        } finally {
            $query->Disconnect();
        }
    }
}
