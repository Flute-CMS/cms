<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use DateTimeImmutable;
use Flute\Core\Players\Values\IdentityRef;

/**
 * A plugin reported a ban or a chat / voice block issued or lifted on the server
 * (`ban.issued`, `ban.lifted`, `comms.issued`, `comms.lifted`). A non-null `ref` is the
 * handle the site sent with its own action: that report confirms it and is not a new
 * sanction. What the plugin says is not verified.
 */
final class PlayerSanctionReported
{
    public const NAME = 'flute.player.sanction_reported';

    /**
     * @param string $kind `ban`, `gag`, `mute`, or `all` for a lift of every chat / voice block
     * @param int $duration seconds, 0 = permanent; always 0 for a lift
     * @param ?string $eventId the plugin's event id, unique per server for 24 hours
     */
    public function __construct(
        public readonly int $serverId,
        public readonly IdentityRef $player,
        public readonly string $kind,
        public readonly bool $lifted,
        public readonly string $reason,
        public readonly int $duration,
        public readonly ?IdentityRef $admin,
        public readonly ?string $adminName,
        public readonly ?string $source,
        public readonly ?string $ref,
        public readonly DateTimeImmutable $at,
        public readonly ?string $eventId = null,
        public readonly ?int $playerId = null,
        public readonly ?int $adminPlayerId = null,
    ) {
    }
}
