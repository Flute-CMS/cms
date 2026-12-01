<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Attributes;

use Attribute;
use Flute\Core\Surfaces\SurfaceKeys;

#[Attribute(Attribute::TARGET_CLASS)]
final class PlayerQuickAction extends Surface
{
    public function key(): string
    {
        return SurfaceKeys::PLAYER_QUICK_ACTION;
    }
}
