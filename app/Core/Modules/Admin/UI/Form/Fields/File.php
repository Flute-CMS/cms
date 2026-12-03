<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Legacy image upload control, kept for old callers; renders the media field. New code uses {@see Media}.
 */
final class File extends Field
{
    public function fieldType(): string
    {
        return 'field-media';
    }

    public function accept(string $accept): static
    {
        return $this->prop('accept', $accept);
    }

    /** No-op: the media field always shows a preview. Kept for old callers. */
    public function image(bool $image = true): static
    {
        return $this->prop('image', $image);
    }
}
