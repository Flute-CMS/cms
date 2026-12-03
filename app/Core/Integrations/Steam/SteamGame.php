<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Steam;

final class SteamGame
{
    public function __construct(
        public readonly int $appId,
        public readonly ?string $name,
        public readonly int $minutesTotal,
        public readonly int $minutesTwoWeeks,
    ) {
    }
}
