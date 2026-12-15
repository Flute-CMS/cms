<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

use Flute\Admin\UI\Schema\Component;

/**
 * Abstract base for form fields. The submission name is both the component id and the `name` prop.
 *
 * @phpstan-consistent-constructor
 */
abstract class Field extends Component
{
    public function __construct(string $name, ?string $label = null)
    {
        parent::__construct($this->fieldType(), $name);

        $this->prop('name', $name);

        if ($label !== null) {
            $this->prop('label', $label);
        }
    }

    /**
     * Same signature as Component::make(): the first argument is the field name (also the component id).
     */
    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    abstract public function fieldType(): string;

    public function name(): string
    {
        return (string) $this->getProp('name', $this->getId());
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    public function required(bool $required = true): static
    {
        return $this->prop('required', $required);
    }

    /** What an empty required field says, in place of the form's generic message. */
    public function requiredMessage(string $message): static
    {
        return $this->prop('requiredMessage', $message);
    }

    public function help(string $help): static
    {
        return $this->prop('help', $help);
    }

    public function placeholder(string $placeholder): static
    {
        return $this->prop('placeholder', $placeholder);
    }

    public function default(mixed $value): static
    {
        return $this->prop('default', $value);
    }

    public function value(mixed $value): static
    {
        return $this->prop('value', $value);
    }

    /**
     * Placeholders shown as chips in the editor; the stored value keeps the exact syntax (brace or mustache).
     *
     * @param list<array{name: string, label?: string, description?: string, sample?: string}> $variables
     */
    public function variables(array $variables, string $syntax = 'brace'): static
    {
        return $this->prop('variables', array_values($variables))->prop('variableSyntax', $syntax);
    }

    /**
     * Flute AI at this field. Textareas have it by default; one-line inputs only when asked; `false` drops it.
     */
    public function ai(bool $on = true): static
    {
        return $this->prop('ai', $on);
    }

    /**
     * Dims the field and reveals a hint while the control named $field matches $value (driven by admin-tables-*.js applyLocks).
     */
    public function lockedWhen(string $field, ?string $value, string $hintKey): static
    {
        return $this->prop('lockField', $field)->prop('lockValue', $value)->prop('lockHint', $hintKey);
    }
}
