<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Support\UrlSanitizer;

/**
 * A `form` component: a bound, dirty-guarded container of {@see Field} children.
 *
 * Holds the bound model values as a flat name => value bag and the field tree; the DirtyGuard baseline is a {@see FormSnapshot} hash.
 *
 * Pure rule runner (`required`, `email`, `min:N`, `max:N`), unit-testable without bootstrap (unlike FluteValidator); rich rules must be validated upstream.
 */
final class Form extends Component
{
    /** @var array<string, mixed> */
    private array $bound = [];

    /** @var array<string, string|array<int, string>> */
    private array $rules = [];

    public function __construct(string $id)
    {
        parent::__construct('form', $id);

        $this->prop('method', 'post');
        $this->prop('dirtyGuard', true);
    }

    /**
     * Same signature as Component::make(); the second argument is ignored, the id is the only identity.
     */
    public static function make(string $id, ?string $ignored = null): static
    {
        return new static($id);
    }

    /**
     * @param array<string, mixed>|object $model
     */
    public function bind(array|object $model): static
    {
        $this->bound = $this->extract($model);
        $this->applyBound($this);

        return $this;
    }

    /**
     * @param iterable<Field|Component> $fields
     */
    public function fields(iterable $fields): static
    {
        foreach ($fields as $field) {
            $this->child($field);
        }

        if ($this->bound !== []) {
            $this->applyBound($this);
        }

        return $this;
    }

    /**
     * Feeds bound values to descendant fields without an explicit value, at any nesting depth.
     */
    private function applyBound(Component $node): void
    {
        foreach ($node->getChildren() as $child) {
            if ($child instanceof Field) {
                $name = $child->name();
                if (array_key_exists($name, $this->bound) && $child->getProp('value') === null) {
                    $child->prop('value', $this->bound[$name]);
                }
            }
            $this->applyBound($child);
        }
    }

    /** Whether any descendant field is `translatable()` — the form then shows the language switcher. */
    public function hasTranslatable(?Component $node = null): bool
    {
        foreach (( $node ?? $this )->getChildren() as $child) {
            if ($child->getProp('translatable') === true || $this->hasTranslatable($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string|array<int, string>> $rules
     */
    public function rules(array $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Submit target. Rejects script-bearing schemes (javascript:, data:, …).
     */
    public function action(string $url): static
    {
        return $this->prop('action', UrlSanitizer::sanitize($url));
    }

    public function method(string $method = 'post'): static
    {
        return $this->prop('method', strtolower($method));
    }

    public function dirtyGuard(bool $enabled = true): static
    {
        return $this->prop('dirtyGuard', $enabled);
    }

    /**
     * Bound model values take precedence over each field's value/default prop.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];

        foreach ($this->getChildren() as $child) {
            if (!$child instanceof Field) {
                continue;
            }

            $name = $child->name();

            if (array_key_exists($name, $this->bound)) {
                $values[$name] = $this->bound[$name];

                continue;
            }

            $value = $child->getProp('value', $child->getProp('default'));

            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        // Bound keys without a matching field still belong to the form state.
        foreach ($this->bound as $key => $value) {
            if (!array_key_exists($key, $values)) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    public function snapshot(): string
    {
        return FormSnapshot::from($this->values())->hash();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> field => first error message (empty when valid)
     */
    public function validate(array $input): array
    {
        $errors = [];

        foreach ($this->rules as $field => $ruleSet) {
            $rules = is_string($ruleSet) ? explode('|', $ruleSet) : $ruleSet;
            $value = $input[$field] ?? null;

            foreach ($rules as $rule) {
                $message = $this->checkRule($field, (string) $rule, $value, $input);

                if ($message !== null) {
                    $errors[$field] = $message;

                    break; // first failing rule per field wins
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $input
     * @param string[]             $dirtyKeys
     * @return array<string, mixed>
     */
    public function onlyDirty(array $input, array $dirtyKeys): array
    {
        return DirtyDiff::onlyDirty($input, $dirtyKeys);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function checkRule(string $field, string $rule, mixed $value, array $input): ?string
    {
        [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
        $name = is_string($name) ? $name : '';
        $name = trim($name);

        return match ($name) {
            'required' => $this->isEmpty($value) ? $this->message($field, 'required') : null,
            'email' => !$this->isEmpty($value) && !filter_var((string) $value, FILTER_VALIDATE_EMAIL)
                ? $this->message($field, 'email')
                : null,
            'max' => !$this->isEmpty($value) && $this->length($value) > (int) $param
                ? $this->message($field, 'max', (string) (int) $param)
                : null,
            'min' => !$this->isEmpty($value) && $this->length($value) < (int) $param
                ? $this->message($field, 'min', (string) (int) $param)
                : null,
            default => null,
        };
    }

    private function isEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        if (is_array($value)) {
            // A translatable field posts one entry per language: filled when any is.
            return array_filter($value, fn(mixed $item): bool => !$this->isEmpty($item)) === [];
        }

        return false;
    }

    private function length(mixed $value): int
    {
        if (is_array($value)) {
            return count($value);
        }

        return mb_strlen((string) $value);
    }

    private function message(string $field, string $rule, ?string $param = null): string
    {
        $label = $this->fieldLabel($field);

        return match ($rule) {
            'required' => sprintf('The %s field is required.', $label),
            'email' => sprintf('The %s field must be a valid email address.', $label),
            'max' => sprintf('The %s field may not be greater than %s.', $label, $param),
            'min' => sprintf('The %s field must be at least %s.', $label, $param),
            default => sprintf('The %s field is invalid.', $label),
        };
    }

    private function fieldLabel(string $field): string
    {
        foreach ($this->getChildren() as $child) {
            if ($child instanceof Field && $child->name() === $field) {
                $label = $child->getProp('label');

                if (is_string($label) && $label !== '') {
                    return $label;
                }
            }
        }

        return $field;
    }

    /**
     * @param array<string, mixed>|object $model
     * @return array<string, mixed>
     */
    private function extract(array|object $model): array
    {
        if (is_array($model)) {
            return self::stringKeyArray($model);
        }

        if (method_exists($model, 'toArray')) {
            $array = $model->toArray();

            if (is_array($array)) {
                return self::stringKeyArray($array);
            }
        }

        return self::stringKeyArray(get_object_vars($model));
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, mixed>
     */
    private static function stringKeyArray(array $values): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
