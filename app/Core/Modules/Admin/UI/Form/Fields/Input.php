<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class Input extends Field
{
    public function fieldType(): string
    {
        return 'field-input';
    }

    /** Date and time types render the kit's date picker, never the browser's own. */
    public function type(string $type): static
    {
        $this->type = match ($type) {
            'date', 'datetime', 'datetime-local', 'time' => 'field-date',
            default => $this->fieldType(),
        };

        return match ($type) {
            'date' => $this->prop('type', $type),
            'datetime' => $this->prop('type', $type)->prop('withTime', true),
            'datetime-local' => $this
                ->prop('type', $type)
                ->prop('withTime', true)
                ->prop('config', ['dateFormat' => 'Y-m-d\\TH:i']),
            'time' => $this->prop('type', $type)->prop('timeOnly', true),
            default => $this->prop('type', $type),
        };
    }

    /** Checked in the browser with the other fields, so every error shows on the first submit; the server still decides. */
    public function pattern(string $regex, string $message): static
    {
        return $this->prop('pattern', $regex)->prop('patternMessage', $message);
    }

    public function suffix(string $suffix): static
    {
        return $this->prop('suffix', $suffix);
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
