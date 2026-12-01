<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class Textarea extends Field
{
    public function fieldType(): string
    {
        return 'field-textarea';
    }

    public function rows(int $rows): static
    {
        return $this->prop('rows', $rows);
    }

    /**
     * Visual editor. `html` stores markup, `markdown` stores Markdown (the
     * toolbar offers only what Markdown holds), `text` stores plain text.
     */
    public function richtext(string $format = 'html'): static
    {
        return $this->prop('editor', 'richtext')->prop('format', $format);
    }

    /**
     * One value per site language: posts `name[<locale>]` on a multilingual site, a plain `name` otherwise.
     * Save with `LocaleText::encode(LocaleText::merge($stored, $ctx->input($name)))`.
     */
    public function translatable(bool $translatable = true): static
    {
        return $this->prop('translatable', $translatable);
    }
}
