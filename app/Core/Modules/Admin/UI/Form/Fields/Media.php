<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Stores a public image URL picked from the media library (under public/assets/uploads).
 */
final class Media extends Field
{
    public function fieldType(): string
    {
        return 'field-media';
    }

    public function accept(string $accept): static
    {
        return $this->prop('accept', $accept);
    }

    /**
     * Crop frame ('1:1', '16:9'); a picked picture of another shape is offered a crop first.
     */
    public function aspect(string $aspect): static
    {
        return $this->prop('aspect', $aspect);
    }
}
