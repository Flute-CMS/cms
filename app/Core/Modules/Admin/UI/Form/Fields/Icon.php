<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Stores an icon path (`sl.linear.home-2`), picked from the icon picker overlay rather than typed.
 */
final class Icon extends Field
{
    public function fieldType(): string
    {
        return 'field-icon';
    }

    /**
     * Pack the picker opens on: `sl`, or `pack.style` to preselect a style. Default `sl.linear`.
     */
    public function package(string $prefix): static
    {
        return $this->prop('package', $prefix);
    }
}
