<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Events;

use DateTimeImmutable;
use Flute\Core\Players\Values\IdentityRef;

/**
 * A plugin reported a death (`player.death`). The `*PlayerId` fields are the players
 * the site already knows — null for one it has not seen in a sync yet. What the
 * plugin says is not verified: do not pay for kills on its word alone.
 */
final class PlayerKilled
{
    public const NAME = 'flute.player.killed';

    public const HITGROUPS = ['head', 'neck', 'chest', 'stomach', 'left_arm', 'right_arm', 'left_leg', 'right_leg'];

    public function __construct(
        public readonly int $serverId,
        public readonly IdentityRef $victim,
        public readonly ?IdentityRef $attacker,
        public readonly ?IdentityRef $assister,
        public readonly string $weapon,
        public readonly bool $headshot,
        public readonly ?string $matchId,
        public readonly ?int $round,
        public readonly DateTimeImmutable $at,
        public readonly ?int $victimPlayerId = null,
        public readonly ?int $attackerPlayerId = null,
        public readonly ?int $assisterPlayerId = null,
        /** Where the fatal hit landed, one of {@see self::HITGROUPS}; null when the plugin does not say. */
        public readonly ?string $hitgroup = null,
    ) {
    }
}
