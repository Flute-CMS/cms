<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Field;

class DatePicker extends Field
{
    /**
     * @var string
     */
    protected $view = 'admin::partials.fields.datepicker';

    /**
     * @var array
     */
    protected $attributes = [
        'class' => 'datepicker-wrapper',
        'name' => '',
        'value' => null,
        'enableTime' => false,
        'noCalendar' => false,
        'time24hr' => true,
        'dateFormat' => null,
        'altFormat' => null,
        'minDate' => null,
        'maxDate' => null,
        'defaultDate' => null,
        'mode' => 'single',
        'inline' => false,
        'disabled' => false,
        'placeholder' => null,
        'allowInput' => true,
        'weekNumbers' => false,
        'locale' => null,
        'yoyo' => false,
    ];

    /**
     * @var array
     */
    protected $inlineAttributes = [
        'name',
        'id',
        'disabled',
        'placeholder',
        'required',
        'tabindex',
    ];

    public function __construct()
    {
        $this->addBeforeRender(function () {
            if (is_null($this->get('value')) && !$this->get('disableFromRequest')) {
                $this->set('value', request()->input($this->get('name')));
            }
        });
    }

    public function enableTime(bool $enableTime = true): self
    {
        return $this->set('enableTime', $enableTime);
    }

    public function noCalendar(bool $noCalendar = true): self
    {
        return $this->set('noCalendar', $noCalendar);
    }

    public function time24hr(bool $time24hr = true): self
    {
        return $this->set('time24hr', $time24hr);
    }

    public function dateFormat(string $format): self
    {
        return $this->set('dateFormat', $format);
    }

    public function altFormat(string $format): self
    {
        return $this->set('altFormat', $format);
    }

    /** @param string $date Date string or "today" */
    public function minDate(string $date): self
    {
        return $this->set('minDate', $date);
    }

    /** @param string $date Date string or "today" */
    public function maxDate(string $date): self
    {
        return $this->set('maxDate', $date);
    }

    public function defaultDate(string $date): self
    {
        return $this->set('defaultDate', $date);
    }

    public function mode(string $mode): self
    {
        return $this->set('mode', $mode);
    }

    public function range(): self
    {
        return $this->mode('range');
    }

    public function multiple(): self
    {
        return $this->mode('multiple');
    }

    public function inline(bool $inline = true): self
    {
        return $this->set('inline', $inline);
    }

    public function disabled(bool $disabled = true): self
    {
        return $this->set('disabled', $disabled);
    }

    public function placeholder(string $placeholder): self
    {
        return $this->set('placeholder', $placeholder);
    }

    public function allowInput(bool $allowInput = true): self
    {
        return $this->set('allowInput', $allowInput);
    }

    public function weekNumbers(bool $weekNumbers = true): self
    {
        return $this->set('weekNumbers', $weekNumbers);
    }

    public function locale(string $locale): self
    {
        return $this->set('locale', $locale);
    }

    public function disableFromRequest(): self
    {
        return $this->set('disableFromRequest', true);
    }

    public function value(mixed $value): self
    {
        return $this->set(
            'value',
            $this->get('disableFromRequest') ? $value : request()->input($this->get('name'), $value),
        );
    }
}
