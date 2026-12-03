<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Attributes;

use Attribute;
use Flute\Core\Surfaces\SurfaceKeys;

#[Attribute(Attribute::TARGET_CLASS)]
final class UserSettingsSection extends Surface
{
    public function key(): string
    {
        return SurfaceKeys::USER_SETTINGS_SECTION;
    }
}
