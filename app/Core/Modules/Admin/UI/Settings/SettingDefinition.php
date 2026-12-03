<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

final class SettingDefinition
{
    public string $key;

    public string $input;

    public string $section = '';

    public string $group = '';

    public string $tier = 'basic';

    public string $control = 'input';

    public string $label = '';

    public string $help = '';

    public string $placeholder = '';

    public bool $required = false;

    /** Changing it needs a fresh sudo confirmation (secrets, security policy, transport). */
    public bool $sensitive = false;

    /** One text per site language: default at the key, others, other languages in its `i18n` side-car. */
    public bool $translatable = false;

    /** @var array<int|string, string>|callable(): array<int|string, string> */
    public $options = [];

    public array $props = [];

    public string $whenField = '';

    public ?string $whenValue = null;

    public string $withinField = '';

    public ?string $withinValue = null;

    /**
     * Ordered condition stack outer → inner. Built by {@see when()} / {@see within()}.
     * Supports 3+ nesting levels (within+when only covered 2 in the form builder).
     *
     * @var list<array{0: string, 1: ?string}>
     */
    public array $conditions = [];

    public string $lockField = '';

    public ?string $lockValue = null;

    public string $lockHint = '';

    /** Optional fix-it link shown next to the lock hint: [href, label translation key]. */
    public array $lockAction = [];

    public mixed $default = null;

    public mixed $value = null;

    public bool $hasValue = false;

    private function __construct(string $configKey)
    {
        $this->key = $configKey;
        $segments = explode('.', $configKey);
        $this->input = (string) end($segments);
    }

    public static function make(string $configKey): self
    {
        return new self($configKey);
    }

    public function input(string $name): self
    {
        $this->input = $name;

        return $this;
    }

    public function section(string $sectionId): self
    {
        $this->section = $sectionId;

        return $this;
    }

    public function group(string $translationKey): self
    {
        $this->group = $translationKey;

        return $this;
    }

    public function tier(string $tier): self
    {
        $this->tier = $tier === 'advanced' ? 'advanced' : 'basic';

        return $this;
    }

    public function advanced(): self
    {
        return $this->tier('advanced');
    }

    public function control(string $control): self
    {
        $this->control = $control;

        return $this;
    }

    public function label(string $translationKey): self
    {
        $this->label = $translationKey;

        return $this;
    }

    public function help(string $translationKey): self
    {
        $this->help = $translationKey;

        return $this;
    }

    public function placeholder(string $translationKey): self
    {
        $this->placeholder = $translationKey;

        return $this;
    }

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function sensitive(bool $sensitive = true): self
    {
        $this->sensitive = $sensitive;

        return $this;
    }

    public function translatable(bool $translatable = true): self
    {
        $this->translatable = $translatable;

        return $this;
    }

    /** @param array<int|string, string>|callable(): array<int|string, string> $options */
    public function options(array|callable $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function props(array $props): self
    {
        $this->props = array_merge($this->props, $props);

        return $this;
    }

    /**
     * Appends a visibility condition; chain calls for deeper nesting.
     */
    public function when(string $field, ?string $value = null): self
    {
        $this->conditions[] = [$field, $value];
        $this->whenField = $field;
        $this->whenValue = $value;

        return $this;
    }

    /**
     * Prepends an outer visibility condition, wrapping existing when() layers.
     */
    public function within(string $field, ?string $value = null): self
    {
        array_unshift($this->conditions, [$field, $value]);
        $this->withinField = $field;
        $this->withinValue = $value;

        return $this;
    }

    /**
     * @return list<array{0: string, 1: ?string}>
     */
    public function conditionStack(): array
    {
        if ($this->conditions !== []) {
            return $this->conditions;
        }

        // Legacy pair without the conditions array (should not happen after when/within).
        $stack = [];
        if ($this->withinField !== '') {
            $stack[] = [$this->withinField, $this->withinValue];
        }
        if ($this->whenField !== '') {
            $stack[] = [$this->whenField, $this->whenValue];
        }

        return $stack;
    }

    /**
     * Keeps the field on screen but dimmed, with a hint, while the named control matches the value (unlike when and within, which hide).
     */
    public function lockedWhen(
        string $field,
        ?string $value,
        string $hintKey,
        string $actionHref = '',
        string $actionLabelKey = '',
    ): self {
        $this->lockField = $field;
        $this->lockValue = $value;
        $this->lockHint = $hintKey;
        $this->lockAction = $actionHref !== '' ? [$actionHref, $actionLabelKey] : [];

        return $this;
    }

    /**
     * The first segment of a section's address; every other address is checked on save, and the old one keeps redirecting.
     */
    public function address(string $default): self
    {
        $this->control = 'address';
        $this->default = $default;
        $this->label = $this->label !== '' ? $this->label : 'validator.address.label';
        $this->help = $this->help !== '' ? $this->help : 'validator.address.help';
        $this->placeholder = $this->placeholder !== '' ? $this->placeholder : $default;
        $this->props += ['maxlength' => 32];

        return $this;
    }

    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    public function value(mixed $value): self
    {
        $this->value = $value;
        $this->hasValue = true;

        return $this;
    }

    public function inputBaseName(): string
    {
        return explode('[', $this->input, 2)[0];
    }

    /** @return array<int|string, string> */
    public function resolveOptions(): array
    {
        return is_callable($this->options) ? (array) ( $this->options )() : $this->options;
    }
}
