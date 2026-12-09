<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Attributes;

use Attribute;
use Flute\Core\Surfaces\SurfaceKeys;

#[Attribute(Attribute::TARGET_CLASS)]
final class StaffDeskAction extends Surface
{
    public function key(): string
    {
        return SurfaceKeys::STAFF_DESK_ACTION;
    }
}
