<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class CellValue
{
    public function __construct(
        public readonly string $label,
        public readonly string $tone = Badge::TONE_NEUTRAL,
        public readonly string $icon = '',
        public readonly ?string $href = null,
    ) {
    }
}
