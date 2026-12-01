<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Events;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * One event reported by a game server plugin, `data` already in its canonical shape.
 * Core attaches no meaning to `$type`; modules subscribe to the types they understand.
 * `playerId` is the site's id of the player known by `identity`.
 */
final class GameLinkEventReceived extends Event
{
    public const NAME = 'flute.gamelink.event';

    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly Server $server,
        public readonly string $type,
        public readonly DateTimeImmutable $at,
        public readonly ?IdentityRef $identity,
        public readonly ?string $name,
        public readonly array $data,
        public readonly ?string $id = null,
        public readonly ?int $playerId = null,
    ) {
    }
}
