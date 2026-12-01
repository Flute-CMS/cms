<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Chooses entities from a list source, a SelectRegistry alias (searched remotely), or options()
 * (value => label, or value => [label, desc, group, color]).
 * Posts what a multiple Select posts (`name[]` plus `name__present`, or `name` in single mode).
 */
final class Picker extends Field
{
    public function fieldType(): string
    {
        return 'field-picker';
    }

    public function source(string $source): static
    {
        return $this->prop('source', $source);
    }

    /**
     * @param array<int|string, string|array{label?: string, desc?: string, group?: string, color?: string}> $options
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }

    /** Only these values of the source are offered (e.g. roles the actor may hand out). */
    public function only(array $values): static
    {
        return $this->prop('only', array_map('strval', $values));
    }

    public function multiple(bool $multiple = true): static
    {
        return $this->prop('multiple', $multiple);
    }

    public function single(): static
    {
        return $this->multiple(false);
    }

    /** The admin may also type a value of their own (a path pattern, an external address). */
    public function allowCustom(bool $custom = true): static
    {
        return $this->prop('custom', $custom);
    }
}
