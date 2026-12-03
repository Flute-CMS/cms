<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;

/**
 * Table/list filter layout: ButtonGroup, Select, Input, DateRange, Checkbox.
 *
 * @phpstan-consistent-constructor
 */
class Filters extends Layout
{
    protected $template = 'admin::partials.layouts.filters';

    protected array $filters = [];

    protected bool $showReset = true;

    protected bool $yoyo = true;

    protected bool $compact = false;

    public static function make(): self
    {
        return new static();
    }

    /**
     * @param array $options [value => label] or [value => ['label' => '', 'icon' => '']]
     */
    public function buttonGroup(string $name, string $label, array $options, mixed $default = null): self
    {
        $this->filters[] = [
            'type' => 'buttonGroup',
            'name' => $name,
            'label' => $label,
            'options' => $this->normalizeButtonGroupOptions($options),
            'value' => $this->requestInput($name, $default),
            'default' => $default,
        ];

        return $this;
    }

    /**
     * @param array $options [value => label]
     */
    public function select(
        string $name,
        string $label,
        array $options,
        mixed $default = null,
        bool $multiple = false,
        bool $allowEmpty = true,
    ): self {
        $this->filters[] = [
            'type' => 'select',
            'name' => $name,
            'label' => $label,
            'options' => $options,
            'value' => $this->requestInput($name, $default),
            'default' => $default,
            'multiple' => $multiple,
            'allowEmpty' => $allowEmpty,
        ];

        return $this;
    }

    public function input(
        string $name,
        string $label,
        string $type = 'text',
        mixed $default = null,
        string $placeholder = '',
    ): self {
        $this->filters[] = [
            'type' => 'input',
            'inputType' => $type,
            'name' => $name,
            'label' => $label,
            'value' => $this->requestInput($name, $default),
            'default' => $default,
            'placeholder' => $placeholder,
        ];

        return $this;
    }

    /** Creates {name}_from and {name}_to request params. */
    public function dateRange(string $name, string $label, array $default = []): self
    {
        $this->filters[] = [
            'type' => 'dateRange',
            'name' => $name,
            'label' => $label,
            'valueFrom' => $this->requestInput($name . '_from', $default['from'] ?? null),
            'valueTo' => $this->requestInput($name . '_to', $default['to'] ?? null),
            'default' => $default,
        ];

        return $this;
    }

    public function checkbox(string $name, string $label, bool $default = false): self
    {
        $value = $this->requestInput($name);
        $this->filters[] = [
            'type' => 'checkbox',
            'name' => $name,
            'label' => $label,
            'value' => $value !== null ? (bool) $value : $default,
            'default' => $default,
        ];

        return $this;
    }

    public function period(string $name = 'period', string $label = '', string $default = '7d'): self
    {
        $options = [
            '7d' => __('admin.filters.periods.7d'),
            '30d' => __('admin.filters.periods.30d'),
            '90d' => __('admin.filters.periods.90d'),
            '180d' => __('admin.filters.periods.180d'),
            '365d' => __('admin.filters.periods.365d'),
            'all' => __('admin.filters.periods.all'),
        ];

        return $this->buttonGroup($name, $label ?: __('admin.filters.period'), $options, $default);
    }

    public function status(string $name = 'status', string $label = '', string $default = 'all'): self
    {
        $options = [
            'all' => __('admin.filters.status.all'),
            'active' => __('admin.filters.status.active'),
            'inactive' => __('admin.filters.status.inactive'),
        ];

        return $this->buttonGroup($name, $label ?: __('admin.filters.status_label'), $options, $default);
    }

    public function withoutReset(): self
    {
        $this->showReset = false;

        return $this;
    }

    public function withoutYoyo(): self
    {
        $this->yoyo = false;

        return $this;
    }

    public function compact(bool $compact = true): self
    {
        $this->compact = $compact;

        return $this;
    }

    public function getValue(string $name): mixed
    {
        foreach ($this->filters as $filter) {
            if ($filter['name'] === $name) {
                return $filter['value'] ?? $filter['default'] ?? null;
            }
        }

        return null;
    }

    public function getValues(): array
    {
        $values = [];
        foreach ($this->filters as $filter) {
            if ($filter['type'] === 'dateRange') {
                $values[$filter['name'] . '_from'] = $filter['valueFrom'];
                $values[$filter['name'] . '_to'] = $filter['valueTo'];
            } else {
                $values[$filter['name']] = $filter['value'] ?? $filter['default'] ?? null;
            }
        }

        return $values;
    }

    public function hasActiveFilters(): bool
    {
        foreach ($this->filters as $filter) {
            if ($filter['type'] === 'dateRange') {
                if (
                    $this->hasNonEmptyFilterValue($filter['valueFrom'] ?? null)
                    || $this->hasNonEmptyFilterValue($filter['valueTo'] ?? null)
                ) {
                    return true;
                }
            } elseif (!$this->filterValuesAreEquivalent($filter['value'] ?? null, $filter['default'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return;
        }

        return view($this->template, [
            'filters' => $this->filters,
            'showReset' => $this->showReset,
            'hasActiveFilters' => $this->hasActiveFilters(),
            'yoyo' => $this->yoyo,
            'compact' => $this->compact,
        ]);
    }

    protected function normalizeButtonGroupOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $value => $option) {
            if (is_string($option)) {
                $normalized[$value] = ['label' => $option, 'icon' => null, 'tooltip' => null];
            } elseif (is_array($option)) {
                $normalized[$value] = [
                    'label' => $option['label'] ?? null,
                    'icon' => $option['icon'] ?? null,
                    'tooltip' => $option['tooltip'] ?? null,
                ];
            }
        }

        return $normalized;
    }

    protected function requestInput(string $name, mixed $default = null): mixed
    {
        return request()->input($name, $default);
    }

    private function filterValuesAreEquivalent(mixed $value, mixed $default): bool
    {
        if (is_scalar($value) && is_scalar($default)) {
            return (string) $value === (string) $default;
        }

        return $value === $default;
    }

    private function hasNonEmptyFilterValue(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
