<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Renders a hidden `0` before the checkbox so an unchecked box still posts a value.
 */
final class CheckBox extends Field
{
    public function fieldType(): string
    {
        return 'field-checkbox';
    }
}
