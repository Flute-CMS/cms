<?php

declare(strict_types = 1);

namespace Flute\Modules\Gamma;

use Flute\Modules\Beta\Contracts\BetaStep;

/** Plugs into Beta when Beta is there (`suggests` + class_exists): a declared soft dependency, not a violation. */
final class OptionalStep implements BetaStep
{
}
