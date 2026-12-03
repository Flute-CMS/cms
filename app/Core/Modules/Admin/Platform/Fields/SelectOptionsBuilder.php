<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\UI\Support\SelectOptionsBuilder as UiSelectOptionsBuilder;

// Compat alias: the builder moved to UI\Support; keeps Platform\Fields\Select references resolving.
class_alias(UiSelectOptionsBuilder::class, __NAMESPACE__ . '\\SelectOptionsBuilder');
