<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class Color extends Field
{
    public function fieldType(): string
    {
        return 'field-color';
    }

    /**
     * @param list<string> $colors Preset hex values rendered as one-click swatches.
     */
    public function presets(array $colors): static
    {
        return $this->prop('presets', array_values($colors));
    }
}
