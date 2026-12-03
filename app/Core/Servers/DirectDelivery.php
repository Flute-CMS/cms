<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use DateTimeImmutable;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkCommands;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Contracts\ExecutesCommands;
use Flute\Core\Servers\Contracts\GameAdapter;
use Flute\Core\Servers\Contracts\GrantsGroups;
use Flute\Core\Servers\Contracts\GroupCarrier;
use Flute\Core\Servers\Contracts\KicksPlayers;
use Flute\Core\Servers\Contracts\PluginEconomy;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use RuntimeException;
use Throwable;

/**
 * Delivery to a server without the plugin: only the actions its game adapter can run itself, inside the request;
 * money moved in the database of an economy plugin ({@see PluginEconomy}) and groups given by a module's own way
 * ({@see GroupCarrier}), on any server that has one.
 */
final class DirectDelivery
{
    /** Action → the adapter contract that carries it out and the capability it needs on the server. */
    private const ROUTES = [
        GameAction::Raw->value => [ExecutesCommands::class, GameAdapter::CAP_EXECUTE_COMMANDS],
        GameAction::Kick->value => [KicksPlayers::class, GameAdapter::CAP_KICK],
        GameAction::GroupAdd->value => [GrantsGroups::class, GameAdapter::CAP_GRANT_GROUPS],
        GameAction::GroupRemove->value => [GrantsGroups::class, GameAdapter::CAP_GRANT_GROUPS],
    ];

    private const ECONOMY = [GameAction::EconomyDeposit->value, GameAction::EconomyWithdraw->value];

    private const GROUPS = [GameAction::GroupAdd->value, GameAction::GroupRemove->value];

    public function __construct(
        private readonly GameAdapterResolver $adapters,
        private readonly CommandDeliveryQueue $queue,
        private readonly LinkAccounts $accounts,
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * The site runs the action itself on this server, with or without a GameLink token.
     *
     * @param ?string $group the group a group action is about: a carrier may take some of a server's groups
     *     and leave the rest to the plugin; null asks whether it takes any
     */
    public function runsOnSite(Server $server, string $action, ?string $group = null): bool
    {
        return (
            in_array($action, self::ECONOMY, true)
            && $this->economy($server) !== null
            || in_array($action, self::GROUPS, true)
            && $this->carrier($server, $group) !== null
        );
    }

    /** False also when the adapter has no access right now (no RCON password, no database, breaker open). */
    public function can(Server $server, string $action, ?string $group = null): bool
    {
        if ($this->runsOnSite($server, $action, $group)) {
            return true;
        }
        [$contract, $capability] = self::ROUTES[$action] ?? [null, null];
        $adapter = $this->adapters->forGame($server->mod);

        try {
            return $contract !== null && $adapter instanceof $contract && $adapter->availableOn($server, $capability);
        } catch (Throwable) {
            return false;
        }
    }

    /** A row that is not pending (a repeated dedupe key) is answered as it is: nothing runs twice. */
    public function run(Server $server, CommandDelivery $delivery): CommandDelivery
    {
        $row = $this->queue->runNow($delivery->id, fn(array $row) => $this->execute($server, $row));
        if ($row !== null) {
            $delivery->status = (string) $row['status'];
            $delivery->last_error = $row['last_error'];
            $delivery->executedAt = $row['executed_at'];
            $delivery->attempts = (int) $row['attempts'];
        }

        return $delivery;
    }

    /** @param array<string, mixed> $row */
    private function execute(Server $server, array $row): void
    {
        $player = isset($row['identity_type'], $row['identity_value'])
            ? new IdentityRef((string) $row['identity_type'], (string) $row['identity_value'])
            : null;
        $wire = LinkCommands::toWire($row, $player !== null ? $this->accounts->userFor($player)?->id : null);
        $action = $wire['action'] ?? GameAction::Raw->value;
        $args = (array) $wire['args'];
        $economy = in_array($action, self::ECONOMY, true) ? $this->economy($server) : null;
        if ($economy !== null) {
            $this->moveMoney($server, $economy, $action, $player, $args);

            return;
        }
        $group = is_scalar($args['group'] ?? null) ? trim((string) $args['group']) : null;
        $carrier = in_array($action, self::GROUPS, true) ? $this->carrier($server, $group) : null;
        if ($carrier !== null) {
            $this->carryGroup($server, $carrier, $action, $player, $args, $row['player_name'] ?? null);

            return;
        }

        $adapter = $this->adapters->forGame($server->mod);
        if (!$this->can($server, $action, $group)) {
            throw new RuntimeException(Exceptions\GameActionUnavailable::NO_LINK);
        }

        if ($adapter instanceof ExecutesCommands && $action === GameAction::Raw->value) {
            $adapter->execute($server, (string) $wire['command']);
        } elseif ($adapter instanceof KicksPlayers && $action === GameAction::Kick->value && $player !== null) {
            $adapter->kick($server, $player, (string) ( $args['reason'] ?? '' ));
        } elseif ($adapter instanceof GrantsGroups && $action === GameAction::GroupAdd->value && $player !== null) {
            $adapter->grant($server, $player, (string) $args['group'], $row['player_name'] ?? null);
        } elseif ($adapter instanceof GrantsGroups && $action === GameAction::GroupRemove->value && $player !== null) {
            $adapter->revoke($server, $player, (string) $args['group']);
        } else {
            throw new RuntimeException(Exceptions\GameActionUnavailable::INVALID_ARGS);
        }
    }

    /** @param array<string, mixed> $args */
    private function moveMoney(
        Server $server,
        PluginEconomy $economy,
        string $action,
        ?IdentityRef $player,
        array $args,
    ): void {
        $amount = (string) ( $args['amount'] ?? '' );
        if ($player === null || preg_match('/\A[1-9]\d{0,9}\z/', $amount) !== 1 || (int) $amount > 2_000_000_000) {
            throw new RuntimeException(Exceptions\GameActionUnavailable::INVALID_ARGS);
        }
        $currency = trim((string) ( $args['currency'] ?? '' ));
        $currency = $currency === '' ? null : $currency;
        $db = $server->db($economy->integration());

        $action === GameAction::EconomyDeposit->value
            ? $economy->deposit($server, $db, $player, (int) $amount, $currency)
            : $economy->withdraw($server, $db, $player, (int) $amount, $currency);
    }

    /** @param array<string, mixed> $args */
    private function carryGroup(
        Server $server,
        GroupCarrier $carrier,
        string $action,
        ?IdentityRef $player,
        array $args,
        mixed $name,
    ): void {
        $group = trim((string) ( $args['group'] ?? '' ));
        if ($player === null || $group === '') {
            throw new RuntimeException(Exceptions\GameActionUnavailable::INVALID_ARGS);
        }
        if ($action === GameAction::GroupRemove->value) {
            $carrier->remove($server, $player, $group);

            return;
        }
        $until = is_string($args['expires_at'] ?? null)
            ? DateTimeImmutable::createFromFormat(DATE_ATOM, $args['expires_at'])
            : null;
        $carrier->add($server, $player, $group, $until ?: null, is_string($name) && $name !== '' ? $name : null);
    }

    private function carrier(Server $server, ?string $group = null): ?GroupCarrier
    {
        foreach ($this->registry->providersAs(SurfaceKeys::GROUP_CARRIER, GroupCarrier::class) as $carrier) {
            if ($carrier->carries($server, $group)) {
                return $carrier;
            }
        }

        return null;
    }

    private function economy(Server $server): ?PluginEconomy
    {
        foreach ($this->registry->providersAs(SurfaceKeys::PLUGIN_ECONOMY, PluginEconomy::class) as $economy) {
            if ($server->hasDb($economy->integration())) {
                return $economy;
            }
        }

        return null;
    }
}
