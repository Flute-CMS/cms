<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\Values\ActionSupport;

/** Rights are the caller's business, as in GameActions. */
final class PlayerNotice
{
    private const MAX_BYTES = 500;

    public function __construct(
        private readonly GameActions $actions,
        private readonly GameAdapterResolver $adapters,
    ) {
    }

    public function identity(Player $player, Server $server): ?IdentityRef
    {
        $user = PlayerService::linkedUser($player);
        $ref = $user instanceof User ? $this->actions->identityFor($user, $server) : null;
        if ($ref !== null) {
            return $ref;
        }

        $type = $this->adapters->forServer($server)?->identityType();
        $own = $type === null ? null : PlayerIdentity::findOne(['player_id' => $player->id, 'type' => $type]);

        return $own === null ? null : new IdentityRef($own->type, $own->externalRef);
    }

    /**
     * A title over the screen where the plugin reports one, then a notification, else a chat line; with
     * `$refreshMenu` the player's cached in-game menu is dropped too, so a page the caller now offers shows up.
     * A plugin that has not reported yet gets the chat line and the refresh: the queue holds them until it does.
     *
     * @param ?string $key dedupe key base: one notice per key, whatever was retried
     * @return list<CommandDelivery> what was queued; empty = nothing reaches this player there
     */
    public function tell(
        Server $server,
        Player $player,
        string $title,
        string $text,
        string $source,
        ?string $key = null,
        bool $refreshMenu = false,
    ): array {
        $identity = $this->identity($player, $server);
        if ($identity === null) {
            return [];
        }
        $title = mb_strcut(trim($title), 0, self::MAX_BYTES);
        $text = mb_strcut(trim($text), 0, self::MAX_BYTES);
        $line = mb_strcut($title === '' ? $text : $title . ': ' . $text, 0, self::MAX_BYTES);

        $plan = [];
        if ($title !== '' && $this->can($server, GameAction::MessageTitle, strict: true)) {
            $plan['title'] = [GameAction::MessageTitle, ['title' => $title]];
        }
        if ($this->can($server, GameAction::Notify, strict: true)) {
            $plan['notify'] = [GameAction::Notify, ['title' => $title === '' ? $text : $title, 'text' => $text]];
        } elseif ($this->can($server, GameAction::MessagePlayer)) {
            $plan['chat'] = [GameAction::MessagePlayer, ['text' => $line]];
        }
        if ($refreshMenu && $this->can($server, GameAction::MenuRefresh)) {
            $plan['menu'] = [GameAction::MenuRefresh, []];
        }

        $sent = [];
        foreach ($plan as $part => [$action, $args]) {
            try {
                $sent[] = $this->actions->send(
                    $server,
                    $action,
                    $args,
                    $source,
                    $identity,
                    $key === null ? null : $key . ':' . $part,
                );
            } catch (GameActionUnavailable $e) {
                logs()->info("PlayerNotice: {$action->value} not queued for server {$server->id}: {$e->reason}");
            }
        }

        return $sent;
    }

    /** `strict`: only what the live plugin said it draws; otherwise also what a silent plugin may still take. */
    private function can(Server $server, GameAction $action, bool $strict = false): bool
    {
        $support = $this->actions->supports($server, $action);

        return $strict ? $support === ActionSupport::Yes : $support !== ActionSupport::No;
    }
}
