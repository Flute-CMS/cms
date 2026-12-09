<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use DateTimeImmutable;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\Values\ActionSupport;
use Flute\Core\Servers\Values\ModuleAction;
use Flute\Core\Support\ElapsedTime;
use InvalidArgumentException;
use Throwable;

/** Rights are the caller's business: this never checks who is asking. */
final class GameActions
{
    private const NAME = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/';
    private const MAX_ARGS = 16;
    private const MAX_ARG_BYTES = 512;

    /** @var array<string, ModuleAction> */
    private array $modules = [];

    public function __construct(
        private readonly CommandDeliveryQueue $queue,
        private readonly ServerConnectTokenService $tokens,
        private readonly GameAdapterResolver $adapters,
        private readonly PlayerService $players,
        private readonly LinkIdentity $identities,
        private readonly DirectDelivery $direct,
    ) {
    }

    /** The first name segment is the module's namespace and may not be core vocabulary. */
    public function register(ModuleAction $action): void
    {
        if (
            preg_match(self::NAME, $action->name) !== 1
            || in_array(strstr($action->name, '.', true), GameAction::RESERVED, true)
        ) {
            throw new InvalidArgumentException("'{$action->name}' is not a module action name.");
        }

        $this->modules[$action->name] = $action;
    }

    /** @return array<string, ModuleAction> */
    public function registered(): array
    {
        return $this->modules;
    }

    /**
     * @param GameAction|string $action a string is a module's namespaced action
     * @param array<string, scalar|null> $args Raw takes ['command' => 'sm_reloadadmins']
     * @param string $source the queuing module
     * @param ?string $dedupeKey ≤ 96 bytes; a repeat answers the delivery already queued
     * @param ?DateTimeImmutable $expiresAt null = the action's default lifetime
     * @param ?bool $requireOnline null = the action's default
     * @param ?string $playerName who the player is on the site, for the deliveries list where only an identity is known
     *
     * @throws GameActionUnavailable nothing was queued
     */
    public function send(
        Server $server,
        GameAction|string $action,
        array $args,
        string $source,
        ?IdentityRef $player = null,
        ?string $dedupeKey = null,
        ?DateTimeImmutable $expiresAt = null,
        ?bool $requireOnline = null,
        ?DateTimeImmutable $notBefore = null,
        ?string $playerName = null,
    ): CommandDelivery {
        [$name, $core, $module] = $this->resolve($action);
        $this->validate($args, $core?->requiredArgs() ?? $module->requiredArgs ?? []);

        if ($player === null && ( $core?->needsPlayer() ?? $module->needsPlayer ?? false )) {
            throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, "{$name} needs a player");
        }
        if ($dedupeKey !== null && ( $dedupeKey === '' || strlen($dedupeKey) > 96 )) {
            throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, 'dedupe key is 1–96 bytes');
        }
        if ($player !== null && $this->identities->tryParse(LinkIdentity::toWire($player)) === null) {
            throw new GameActionUnavailable(GameActionUnavailable::NO_IDENTITY, "invalid {$player->type} identity");
        }

        match ($this->supports($server, $action)) {
            ActionSupport::No => throw new GameActionUnavailable(
                $this->tokens->hasToken($server)
                    ? GameActionUnavailable::UNSUPPORTED_ACTION
                    : GameActionUnavailable::NO_LINK,
                $name,
            ),
            default => null,
        };

        $group = is_scalar($args['group'] ?? null) ? (string) $args['group'] : null;
        $direct = !$this->tokens->hasToken($server) || $this->direct->runsOnSite($server, $name, $group);
        if ($direct && $notBefore !== null && $notBefore > new DateTimeImmutable()) {
            throw new GameActionUnavailable(GameActionUnavailable::NO_LINK, 'a delayed action needs the plugin');
        }

        $ttl = $core?->defaultTtl() ?? $module?->ttl;
        $requireOnline ??= $player !== null && ( $core?->defaultRequireOnline() ?? $module->requireOnline ?? false );
        $expiresAt ??= $ttl !== null ? ElapsedTime::shift($notBefore ?? new DateTimeImmutable(), $ttl) : null;
        $playerId = $player !== null ? $this->playerId($player) : null;

        // Nobody sweeps a tokenless server's queue twice: one attempt, run right here.
        $attempts = $direct ? 1 : 3;
        $delivery = $core === GameAction::Raw
            ? $this->queue->enqueueCommand(
                $server->id,
                (string) $args['command'],
                $source,
                $player,
                $playerName,
                requireOnline: $requireOnline,
                notBefore: $notBefore,
                expiresAt: $expiresAt,
                maxAttempts: $attempts,
                playerId: $playerId,
                dedupeKey: $dedupeKey,
            )
            : $this->queue->enqueueAction(
                $server->id,
                $name,
                $args,
                $source,
                $player,
                $playerName,
                requireOnline: $requireOnline,
                notBefore: $notBefore,
                expiresAt: $expiresAt,
                maxAttempts: $attempts,
                playerId: $playerId,
                dedupeKey: $dedupeKey,
            );

        return $direct ? $this->direct->run($server, $delivery) : $delivery;
    }

    /**
     * A silent plugin is Unknown, not No: the queue holds the action until it returns.
     * A server without a GameLink token takes only what its game adapter can do itself. What the site runs
     * itself ({@see DirectDelivery::runsOnSite()}: a plugin economy, a group carrier) is used with or without a token.
     * A module action declared for other games is No on this server's game.
     */
    public function supports(Server $server, GameAction|string $action): ActionSupport
    {
        if ($this->module($action)?->runsOn($server) === false) {
            return ActionSupport::No;
        }
        if ($this->direct->runsOnSite($server, $action instanceof GameAction ? $action->value : $action)) {
            return ActionSupport::Yes;
        }
        if (!$this->tokens->hasToken($server)) {
            return $this->direct->can($server, $action instanceof GameAction ? $action->value : $action)
                ? ActionSupport::Yes
                : ActionSupport::No;
        }
        if (LinkLiveState::get($server->id) === null) {
            return ActionSupport::Unknown;
        }

        $name = $action instanceof GameAction ? $action->value : $action;

        return in_array($name, LinkLiveState::actions($server->id), true) ? ActionSupport::Yes : ActionSupport::No;
    }

    /**
     * @param iterable<Server> $servers
     * @return list<Server> servers that can run the action, or may once their plugin returns
     */
    public function capableServers(iterable $servers, GameAction|string $action): array
    {
        $capable = [];
        foreach ($servers as $server) {
            if ($this->supports($server, $action) !== ActionSupport::No) {
                $capable[] = $server;
            }
        }

        return $capable;
    }

    /**
     * Servers a picker offers for the action: those of its game, unless a live plugin there lacks it. A server
     * whose plugin is not connected yet stays, so a seller can set a reward up before linking the server.
     *
     * @param iterable<Server> $servers
     * @return list<Server>
     */
    public function offeredServers(iterable $servers, GameAction|string $action): array
    {
        $offered = [];
        foreach ($servers as $server) {
            if ($this->module($action)?->runsOn($server) === false) {
                continue;
            }
            if (!$this->tokens->hasToken($server) || $this->supports($server, $action) !== ActionSupport::No) {
                $offered[] = $server;
            }
        }

        return $offered;
    }

    private function module(GameAction|string $action): ?ModuleAction
    {
        return is_string($action) ? $this->modules[$action] ?? null : null;
    }

    /**
     * A variant of the game's type (`minecraft_offline` for `minecraft`) counts when the
     * server's auth mode takes it.
     */
    public function identityFor(User $user, Server $server): ?IdentityRef
    {
        return $this->identitiesFor($user, $server)[0] ?? null;
    }

    /**
     * Every identity of the user this server knows players by (an account may hold two Steam ids after a
     * merge): those of the game's own type, or else its variants the server's auth mode takes.
     *
     * @return list<IdentityRef>
     */
    public function identitiesFor(User $user, Server $server): array
    {
        $type = $this->adapters->forServer($server)?->identityType() ?? $this->identities->typeForGame($server->mod);
        // A game queried the Steam way knows its players by Steam, adapter or not.
        $type ??= GameCatalog::has($server->mod) && GameCatalog::protocol($server->mod) === GameCatalog::VALVE
            ? PlayerIdentity::TYPE_STEAM
            : null;
        if ($type === null) {
            return [];
        }

        $exact = [];
        $variants = [];
        foreach ($this->players->playersOf($user) as $player) {
            // The relation is not loaded for a player reached through one of its identities.
            $identities = $player->identities === [] && isset($player->id)
                ? PlayerIdentity::findAll(['player.id' => $player->id])
                : $player->identities;

            foreach ($identities as $identity) {
                $ref = new IdentityRef($identity->type, $identity->externalRef);
                if (!$this->identities->acceptsOn($server, $ref)) {
                    continue;
                }
                if ($identity->type === $type) {
                    $exact[$ref->type . ':' . $ref->value] = $ref;
                } elseif (str_starts_with($identity->type, $type . '_')) {
                    $variants[$ref->type . ':' . $ref->value] = $ref;
                }
            }
        }

        return array_values($exact !== [] ? $exact : $variants);
    }

    /** @return array{string, ?GameAction, ?ModuleAction} */
    private function resolve(GameAction|string $action): array
    {
        $core = $action instanceof GameAction ? $action : GameAction::tryFrom($action);
        if ($core !== null) {
            return [$core->value, $core, null];
        }

        if (preg_match(self::NAME, $action) !== 1 || in_array(strstr($action, '.', true), GameAction::RESERVED, true)) {
            throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, "unknown action '{$action}'");
        }

        return [$action, null, $this->modules[$action] ?? null];
    }

    /**
     * Arguments are flat data: a structure (a match roster, a rule set) is state a
     * sync contributor carries, not an action argument.
     *
     * @param array<mixed> $args
     * @param list<string> $required
     */
    private function validate(array $args, array $required): void
    {
        if (count($args) > self::MAX_ARGS) {
            throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, 'too many arguments');
        }

        foreach ($args as $key => $value) {
            if (
                !is_string($key)
                || $value !== null && !is_scalar($value)
                || is_string($value) && strlen($value) > self::MAX_ARG_BYTES
            ) {
                throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, "argument '{$key}'");
            }
        }

        foreach ($required as $key) {
            if (!isset($args[$key]) || $key === 'command' && trim((string) $args[$key]) === '') {
                throw new GameActionUnavailable(GameActionUnavailable::INVALID_ARGS, "missing '{$key}'");
            }
        }
    }

    private function playerId(IdentityRef $player): ?int
    {
        try {
            return $this->players->resolvePlayer($player)?->id;
        } catch (Throwable) {
            return null;
        }
    }
}
