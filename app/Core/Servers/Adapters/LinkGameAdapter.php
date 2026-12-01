<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Adapters;

use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\Contracts\ExecutesCommands;
use Flute\Core\Servers\Contracts\GameAdapter;
use Flute\Core\Servers\Contracts\GrantsGroups;
use Flute\Core\Servers\Contracts\KicksPlayers;

/**
 * Actions go to the GameLink plugin's queue; the game's own adapter handles one the live plugin never reported.
 */
final class LinkGameAdapter implements GameAdapter, ExecutesCommands, KicksPlayers, GrantsGroups
{
    private const SOURCE = 'adapter';

    private const LINK_CAPS = [self::CAP_EXECUTE_COMMANDS, self::CAP_KICK, self::CAP_GRANT_GROUPS];

    public function __construct(
        private readonly ?GameAdapter $base,
        private readonly string $mod,
        private readonly CommandDeliveryQueue $queue,
        private readonly ?string $identityType = null,
    ) {
    }

    public function game(): string
    {
        return $this->base?->game() ?? strtolower($this->mod);
    }

    public function serves(string $game): bool
    {
        return $this->base?->serves($game) ?? strtolower(trim($game)) === strtolower($this->mod);
    }

    public function capabilities(): array
    {
        return array_values(array_unique(array_merge($this->base?->capabilities() ?? [], self::LINK_CAPS)));
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    public function availableOn(Server $server, string $capability): bool
    {
        $action = match ($capability) {
            self::CAP_EXECUTE_COMMANDS => 'raw',
            self::CAP_KICK => 'player.kick',
            self::CAP_GRANT_GROUPS => 'group.add',
            default => null,
        };

        return (
            $action !== null
            && $this->viaLink($server, $action)
            || ( $this->base?->availableOn($server, $capability) ?? false )
        );
    }

    public function identityType(): string
    {
        return (
            $this->base?->identityType() ?? $this->identityType
            ?? ( strtolower($this->mod) === 'minecraft' ? PlayerIdentity::TYPE_MINECRAFT : PlayerIdentity::TYPE_STEAM )
        );
    }

    public function execute(Server $server, string $command): string
    {
        if (!$this->viaLink($server, 'raw') && $this->base instanceof ExecutesCommands) {
            return $this->base->execute($server, $command);
        }

        $delivery = $this->queue->enqueueCommand($server->id, $command, self::SOURCE);

        return 'queued #' . $delivery->id;
    }

    public function kick(Server $server, IdentityRef $identity, string $reason = ''): void
    {
        if (!$this->viaLink($server, 'player.kick') && $this->base instanceof KicksPlayers) {
            $this->base->kick($server, $identity, $reason);

            return;
        }

        $this->queue->enqueueAction($server->id, 'player.kick', ['reason' => $reason], self::SOURCE, player: $identity);
    }

    public function groups(Server $server): array
    {
        if ($this->base instanceof GrantsGroups && $this->base->availableOn($server, self::CAP_GRANT_GROUPS)) {
            return $this->base->groups($server);
        }

        $groups = [];
        foreach ((array) ( LinkLiveState::get($server->id)['players'] ?? [] ) as $player) {
            $groups = array_merge($groups, (array) ( $player['groups'] ?? [] ));
        }

        return array_values(array_unique($groups));
    }

    public function groupsOf(Server $server, IdentityRef $identity): array
    {
        foreach ((array) ( LinkLiveState::get($server->id)['players'] ?? [] ) as $player) {
            if (( $player['identity']['value'] ?? null ) === $identity->value) {
                return array_values((array) ( $player['groups'] ?? [] ));
            }
        }

        return (
            $this->base instanceof GrantsGroups && $this->base->availableOn($server, self::CAP_GRANT_GROUPS)
                ? $this->base->groupsOf($server, $identity)
                : []
        );
    }

    public function grant(Server $server, IdentityRef $identity, string $group, ?string $displayName = null): void
    {
        if (!$this->viaLink($server, 'group.add') && $this->base instanceof GrantsGroups) {
            $this->base->grant($server, $identity, $group, $displayName);

            return;
        }

        $this->queue->enqueueAction(
            $server->id,
            'group.add',
            ['group' => $group],
            self::SOURCE,
            player: $identity,
            playerName: $displayName,
        );
    }

    public function revoke(Server $server, IdentityRef $identity, string $group): void
    {
        if (!$this->viaLink($server, 'group.remove') && $this->base instanceof GrantsGroups) {
            $this->base->revoke($server, $identity, $group);

            return;
        }

        $this->queue->enqueueAction($server->id, 'group.remove', ['group' => $group], self::SOURCE, player: $identity);
    }

    /** Unknown plugin (no heartbeat yet) → queue; a live plugin must have reported the action. */
    private function viaLink(Server $server, string $action): bool
    {
        $state = LinkLiveState::get($server->id);

        return (
            $state === null
            || $this->base === null
            || in_array($action, (array) ( $state['platform']['actions'] ?? [] ), true)
        );
    }
}
