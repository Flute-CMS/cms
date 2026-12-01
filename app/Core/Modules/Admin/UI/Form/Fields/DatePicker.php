<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Markup contract for the native datepicker, upgraded by initDatePickers on load and after htmx swaps.
 */
final class DatePicker extends Field
{
    public function fieldType(): string
    {
        return 'field-date';
    }

    public function withTime(bool $withTime = true): static
    {
        return $this->prop('withTime', $withTime);
    }

    public function timeOnly(bool $timeOnly = true): static
    {
        return $this->prop('timeOnly', $timeOnly);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function config(array $config): static
    {
        return $this->prop('config', $config);
    }
}
