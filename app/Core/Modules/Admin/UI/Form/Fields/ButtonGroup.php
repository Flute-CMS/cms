<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Segmented single choice: a row of buttons for a small set of mutually exclusive modes.
 */
final class ButtonGroup extends Field
{
    public function fieldType(): string
    {
        return 'field-buttongroup';
    }

    /**
     * @param array<int|string, string> $options value => label
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }
}
