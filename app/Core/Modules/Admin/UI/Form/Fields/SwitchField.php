<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class SwitchField extends Field
{
    public function fieldType(): string
    {
        return 'field-switch';
    }
}
