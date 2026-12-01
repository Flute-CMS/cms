<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Steam;

final class SteamBans
{
    public function __construct(
        public readonly bool $vacBanned,
        public readonly int $vacBans,
        public readonly int $gameBans,
        public readonly int $daysSinceLastBan,
        public readonly bool $communityBanned,
        public readonly string $economyBan,
    ) {
    }
}
