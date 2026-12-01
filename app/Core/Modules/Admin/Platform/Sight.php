<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Flute\Admin\Platform\Fields\Sight as FieldsSight;

// Compat alias for extensions still naming the old location.
class_alias(FieldsSight::class, __NAMESPACE__ . '\\Sight');
