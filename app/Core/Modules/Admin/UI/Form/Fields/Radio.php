<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class Radio extends Field
{
    public function fieldType(): string
    {
        return 'field-radio';
    }

    /**
     * @param array<int|string, string|array{string, string}> $options value => label, or value => [label, description]:
     *     described options stack into a list instead of a segmented row
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }
}
