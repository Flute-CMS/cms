<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Adapters;

use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\SteamId;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Rcon\RconService;
use Flute\Core\Servers\Contracts\ExecutesCommands;
use Flute\Core\Servers\Contracts\GameAdapter;
use Flute\Core\Servers\Contracts\GrantsGroups;
use Flute\Core\Servers\Contracts\KicksPlayers;
use Flute\Core\Surfaces\Attributes\GameAdapter as GameAdapterAttribute;
use InvalidArgumentException;
use RuntimeException;

/**
 * CS2 / CS:GO adapter: console actions go through RconService; groups are written to SourceMod's admin SQL tables.
 * Group names come from sm_groups: the adapter never invents them.
 *
 * Identity: steam. sm_admins rows use authtype 'steam' with STEAM_1:X:Y, the form every SourceMod install matches.
 */
#[GameAdapterAttribute]
final class Cs2Adapter implements GameAdapter, ExecutesCommands, KicksPlayers, GrantsGroups
{
    public const DB_INTEGRATION = 'sourcemod';

    private const SERVES = ['cs2', 'csgo', 'cs:go', 'counter-strike 2', '730'];

    private const CAPS = [
        self::CAP_GRANT_GROUPS,
        self::CAP_KICK,
        self::CAP_CONSOLE,
        self::CAP_RCON,
        self::CAP_EXECUTE_COMMANDS,
    ];

    public function __construct(
        private readonly RconService $rcon,
    ) {
    }

    public function game(): string
    {
        return 'cs2';
    }

    public function serves(string $game): bool
    {
        return in_array(strtolower(trim($game)), self::SERVES, true);
    }

    public function capabilities(): array
    {
        return self::CAPS;
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, self::CAPS, true);
    }

    public function availableOn(Server $server, string $capability): bool
    {
        if (!$this->supports($capability)) {
            return false;
        }

        if ($capability === self::CAP_GRANT_GROUPS) {
            return $server->hasDb(self::DB_INTEGRATION);
        }

        return $this->rcon->isAvailable($server);
    }

    public function identityType(): string
    {
        return PlayerIdentity::TYPE_STEAM;
    }

    public function execute(Server $server, string $command): string
    {
        return $this->rcon->execute($server, $command);
    }

    public function kick(Server $server, IdentityRef $identity, string $reason = ''): void
    {
        $steam2 = $this->steam2($identity);
        $reason = str_replace(['"', ';', "\n", "\r"], '', $reason);

        $this->rcon->execute($server, sprintf('sm_kick "#%s" "%s"', $steam2, $reason));
    }

    public function groups(Server $server): array
    {
        $rows = $server->db(self::DB_INTEGRATION)->select()->from('sm_groups')->columns('name')->fetchAll();

        return array_values(array_map(static fn(array $row): string => (string) $row['name'], $rows));
    }

    public function groupsOf(Server $server, IdentityRef $identity): array
    {
        $db = $server->db(self::DB_INTEGRATION);
        $adminId = $this->findAdminId($db, $this->steam2($identity));
        if ($adminId === null) {
            return [];
        }

        $links = $db->select()->from('sm_admins_groups')->columns('group_id')->where('admin_id', $adminId)->fetchAll();

        if ($links === []) {
            return [];
        }

        $rows = $db
            ->select()
            ->from('sm_groups')
            ->columns('name')
            ->where('id', 'IN', array_map(static fn(array $l): int => (int) $l['group_id'], $links))
            ->fetchAll();

        return array_values(array_map(static fn(array $row): string => (string) $row['name'], $rows));
    }

    public function grant(Server $server, IdentityRef $identity, string $group, ?string $displayName = null): void
    {
        $steam2 = $this->steam2($identity);
        $db = $server->db(self::DB_INTEGRATION);

        $groupRow = $db->select()->from('sm_groups')->where('name', $group)->fetchAll();
        if ($groupRow === []) {
            throw new InvalidArgumentException(sprintf(
                'SourceMod group "%s" does not exist on server #%d.',
                $group,
                $server->id,
            ));
        }
        $groupId = (int) $groupRow[0]['id'];

        $adminId = $this->findAdminId($db, $steam2);
        if ($adminId === null) {
            $db
                ->insert('sm_admins')
                ->values([
                    'authtype' => 'steam',
                    'identity' => $steam2,
                    'flags' => '',
                    'name' => $displayName ?? $steam2,
                    'immunity' => 0,
                ])
                ->run();

            $adminId = $this->findAdminId($db, $steam2);
            if ($adminId === null) {
                throw new RuntimeException('sm_admins insert did not persist.');
            }
        }

        $existing = $db
            ->select()
            ->from('sm_admins_groups')
            ->where('admin_id', $adminId)
            ->where('group_id', $groupId)
            ->count();

        if ($existing > 0) {
            return;
        }

        $order = (int) $db->select()->from('sm_admins_groups')->where('admin_id', $adminId)->count();

        $db
            ->insert('sm_admins_groups')
            ->values([
                'admin_id' => $adminId,
                'group_id' => $groupId,
                'inherit_order' => $order + 1,
            ])
            ->run();
    }

    public function revoke(Server $server, IdentityRef $identity, string $group): void
    {
        $db = $server->db(self::DB_INTEGRATION);

        $adminId = $this->findAdminId($db, $this->steam2($identity));
        if ($adminId === null) {
            return;
        }

        $groupRow = $db->select()->from('sm_groups')->where('name', $group)->fetchAll();
        if ($groupRow === []) {
            return;
        }

        $db->delete('sm_admins_groups', [
            'admin_id' => $adminId,
            'group_id' => (int) $groupRow[0]['id'],
        ])->run();
    }

    private function findAdminId(\Cycle\Database\DatabaseInterface $db, string $steam2): ?int
    {
        // SourceMod matches 'steam' identities against several notations;
        // installs in the wild store STEAM_0:* and STEAM_1:* interchangeably,
        // so both spellings of the same account must be looked up.
        $alternate = str_starts_with($steam2, 'STEAM_1:')
            ? 'STEAM_0:' . substr($steam2, 8)
            : 'STEAM_1:' . substr($steam2, 8);

        $rows = $db
            ->select()
            ->from('sm_admins')
            ->columns('id')
            ->where('authtype', 'steam')
            ->where('identity', 'IN', [$steam2, $alternate])
            ->fetchAll();

        return $rows === [] ? null : (int) $rows[0]['id'];
    }

    private function steam2(IdentityRef $identity): string
    {
        if ($identity->type !== PlayerIdentity::TYPE_STEAM) {
            throw new InvalidArgumentException(sprintf(
                'Cs2Adapter expects a %s identity, got "%s".',
                PlayerIdentity::TYPE_STEAM,
                $identity->type,
            ));
        }

        $steam64 = SteamId::toSteam64($identity->value);
        $steam2 = $steam64 === null ? null : SteamId::toSteam2($steam64);
        if ($steam2 === null) {
            throw new InvalidArgumentException(sprintf('Unrecognized steam identity "%s".', $identity->value));
        }

        return $steam2;
    }
}
