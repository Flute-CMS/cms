<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/** One row of a {@see PanelSection}: the same two-line row the moderation lists use. */
final class PanelRow
{
    /**
     * @param ?string $chip short status shown on the row
     * @param string $tone one of {@see Badge}::TONE_*, colours the chip
     * @param ?int $playerId opens that player in the panel
     * @param ?string $url opens elsewhere; ignored when `$playerId` is set
     */
    public function __construct(
        public readonly string $title,
        public readonly string $meta = '',
        public readonly ?string $chip = null,
        public readonly string $tone = Badge::TONE_NEUTRAL,
        public readonly ?int $playerId = null,
        public readonly ?string $url = null,
    ) {
    }
}
