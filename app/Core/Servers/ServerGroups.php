<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Database\Entities\ServerGroupMember;

/**
 * Resolves server-group membership. Membership is a plain pivot, so a group-wide query resolves to server ids without ORM eager-loading.
 */
final class ServerGroups
{
    /**
     * Server ids that belong to a group.
     *
     * @return list<int>
     */
    public function serverIdsIn(int $groupId): array
    {
        $ids = [];
        foreach (ServerGroupMember::findAll(['server_group_id' => $groupId]) as $member) {
            if ($member instanceof ServerGroupMember) {
                $ids[] = $member->server_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Group ids a server belongs to.
     *
     * @return list<int>
     */
    public function groupIdsFor(int $serverId): array
    {
        $ids = [];
        foreach (ServerGroupMember::findAll(['server_id' => $serverId]) as $member) {
            if ($member instanceof ServerGroupMember) {
                $ids[] = $member->server_group_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<Server>
     */
    public function servers(ServerGroup $group): array
    {
        $ids = $this->serverIdsIn($group->id);

        return $ids === [] ? [] : array_values([...Server::findAll(['id' => ['in' => new Parameter($ids)]])]);
    }

    /**
     * @return list<ServerGroup>
     */
    public function groups(Server $server): array
    {
        $ids = $this->groupIdsFor($server->id);

        return $ids === [] ? [] : array_values([...ServerGroup::findAll(['id' => ['in' => new Parameter($ids)]])]);
    }

    /**
     * Replace a group's members with exactly $serverIds.
     *
     * @param list<int> $serverIds
     */
    public function sync(int $groupId, array $serverIds): void
    {
        $wanted = array_values(array_unique(array_map('intval', $serverIds)));
        $existing = $this->serverIdsIn($groupId);

        $this->applyDiff(
            static fn(int $serverId): array => ['server_group_id' => $groupId, 'server_id' => $serverId],
            $existing,
            $wanted,
            'server_group_id',
            $groupId,
            'server_id',
        );
    }

    /**
     * Replace a server's group memberships with exactly $groupIds.
     *
     * @param list<int> $groupIds
     */
    public function syncForServer(int $serverId, array $groupIds): void
    {
        $wanted = array_values(array_unique(array_map('intval', $groupIds)));
        $existing = $this->groupIdsFor($serverId);

        $this->applyDiff(
            static fn(int $groupId): array => ['server_group_id' => $groupId, 'server_id' => $serverId],
            $existing,
            $wanted,
            'server_id',
            $serverId,
            'server_group_id',
        );
    }

    /**
     * The groups holding any of the servers, in the admin's order, as heading => server ids; a server in several
     * groups is listed under the first. Servers in no group are left out, and so is any key that is no server id.
     * `$first` are options that are not servers ("all servers"): with any group found they open the list under no
     * heading instead of falling under "No group".
     *
     * @param list<int|string> $serverIds
     * @param list<int|string> $first
     * @return array<string, list<int|string>>
     */
    public function sections(array $serverIds, array $first = []): array
    {
        $serverIds = array_values(array_filter(
            array_map(static fn(int|string $id): int => is_int($id) || ctype_digit($id) ? (int) $id : 0, $serverIds),
            static fn(int $id): bool => $id > 0,
        ));
        if ($serverIds === []) {
            return [];
        }
        $groupOf = [];
        foreach (ServerGroupMember::findAll(['server_id' => ['in' => new Parameter($serverIds)]]) as $member) {
            if ($member instanceof ServerGroupMember) {
                $groupOf[$member->server_id][] = $member->server_group_id;
            }
        }
        if ($groupOf === []) {
            return [];
        }
        $groups = rep(ServerGroup::class)->select()->orderBy('position')->orderBy('id')->fetchAll();
        $sections = [];
        $placed = [];
        foreach ($groups as $group) {
            foreach ($serverIds as $id) {
                if (!isset($placed[$id]) && in_array($group->id, $groupOf[$id] ?? [], true)) {
                    $sections[$group->name][] = $id;
                    $placed[$id] = true;
                }
            }
        }

        return $sections === [] || $first === [] ? $sections : ['' => $first] + $sections;
    }

    public function count(): int
    {
        return (int) rep(ServerGroup::class)->select()->count();
    }

    /**
     * @param callable(int): array{server_group_id: int, server_id: int} $rowFor
     * @param list<int> $existing
     * @param list<int> $wanted
     */
    private function applyDiff(
        callable $rowFor,
        array $existing,
        array $wanted,
        string $ownerColumn,
        int $ownerId,
        string $otherColumn,
    ): void {
        $toAdd = array_diff($wanted, $existing);
        $toRemove = array_diff($existing, $wanted);

        db()->begin();
        try {
            foreach ($toRemove as $otherId) {
                $member = ServerGroupMember::findOne([
                    $ownerColumn => $ownerId,
                    $otherColumn => $otherId,
                ]);
                if ($member instanceof ServerGroupMember) {
                    $member->delete();
                }
            }

            foreach ($toAdd as $otherId) {
                $row = $rowFor($otherId);
                $member = new ServerGroupMember();
                $member->server_group_id = $row['server_group_id'];
                $member->server_id = $row['server_id'];
                $member->save();
            }

            db()->commit();
        } catch (\Throwable $e) {
            db()->rollback();

            throw $e;
        }
    }
}
