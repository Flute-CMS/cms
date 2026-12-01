<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Values;

use Flute\Core\UI\Duration;

/**
 * An input a module asks from the visitor (action form, profile settings section).
 * The core renders it with the kit and validates the posted value.
 */
final class Field
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER = 'number';
    public const SELECT = 'select';
    public const TOGGLE = 'toggle';

    /** One of a few options shown side by side; validated like a select. */
    public const SEGMENT = 'segment';

    /** A calendar day, posted and returned as `Y-m-d`. */
    public const DATE = 'date';

    /**
     * A term, drawn by `<x-duration-field>` and returned in seconds (0 = forever). `options` are the
     * presets (seconds as keys; a `0` key offers "forever"), `max` the longest term in seconds.
     */
    public const DURATION = 'duration';

    /**
     * Several of the options at once, posted as `name[]`; comes back as a list of option keys (empty = none).
     * Up to CHECKLIST_MAX options are drawn as checkboxes (with a search and folded groups past
     * CHECKLIST_COMPACT), more as a multiple select.
     */
    public const MULTI = 'multi';

    public const CHECKLIST_MAX = 100;

    public const CHECKLIST_COMPACT = 8;

    private const TYPES = [
        self::TEXT,
        self::TEXTAREA,
        self::NUMBER,
        self::SELECT,
        self::TOGGLE,
        self::SEGMENT,
        self::DATE,
        self::DURATION,
        self::MULTI,
    ];

    private const DEFAULT_MAX = [self::TEXT => 255, self::TEXTAREA => 5000];

    /**
     * @param array<int|string, string> $options value => label, for a select or a segment (a numeric value is an int key)
     * @param ?int $max longest text, or the largest number
     * @param ?int $min the smallest number
     * @param array<string, string|list<string>> $showIf other field => the value(s) it must hold for this
     *     one to be asked; a field that is not asked is neither shown nor validated and comes back null
     * @param bool $half a short field that may stand beside the next `half` field asked under the same
     *     conditions (an amount and its upper bound); a host without columns draws it full width
     * @param bool $mentions a text field whose `@login` the module turns into mentions: the writer gets login hints
     * @param array<string, list<int|string>> $groups heading => option keys: a select lists its options under them, a
     *     multi field drawn as checkboxes ticks a heading's options at once; options under no heading follow the groups
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = self::TEXT,
        public readonly bool $required = false,
        public readonly mixed $value = null,
        public readonly array $options = [],
        public readonly ?int $max = null,
        public readonly string $description = '',
        public readonly array $showIf = [],
        public readonly bool $half = false,
        public readonly bool $mentions = false,
        public readonly array $groups = [],
        public readonly ?int $min = null,
    ) {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/i', $name) !== 1 || str_starts_with($name, '_')) {
            throw new \InvalidArgumentException(sprintf('Field name "%s" is not a plain identifier.', $name));
        }
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown field type "%s".', $type));
        }
    }

    /**
     * @param list<self> $fields
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<string, string>} cleaned values (declared names only) and errors by name
     */
    public static function check(array $fields, array $input): array
    {
        $values = [];
        $errors = [];
        foreach ($fields as $field) {
            if (!$field->asked($input)) {
                $values[$field->name] = null;

                continue;
            }
            [$value, $error] = match ($field->type) {
                self::DURATION => $field->readDuration($input),
                self::MULTI => $field->readMany($input[$field->name] ?? null),
                default => $field->read($input[$field->name] ?? null),
            };
            if ($error !== null) {
                $errors[$field->name] = $error;

                continue;
            }
            $values[$field->name] = $value;
        }

        return [$values, $errors];
    }

    /** @param array<string, mixed> $input */
    public function asked(array $input): bool
    {
        foreach ($this->showIf as $other => $expected) {
            $actual = $input[$other] ?? '';
            if (!is_scalar($actual) || !in_array((string) $actual, (array) $expected, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $input the field posts seconds, or an amount and a unit without the script
     * @return array{0: ?int, 1: ?string}
     */
    private function readDuration(array $input): array
    {
        $seconds = Duration::fromInput($input, $this->name);
        if ($seconds === null) {
            return [null, $this->required ? $this->message('required') : null];
        }
        if ($seconds === 0 && !array_key_exists(0, $this->options)) {
            return [null, $this->message('required')];
        }
        if ($seconds > 0 && $this->max !== null && $seconds > $this->max) {
            return [
                null,
                function_exists('__') ? __('def.duration.max', ['limit' => Duration::label($this->max)]) : 'max',
            ];
        }

        return [$seconds, null];
    }

    /** @return array{0: list<int|string>, 1: ?string} the chosen option keys, in the options' order */
    private function readMany(mixed $raw): array
    {
        $posted = array_map(
            strval(...),
            array_filter((array) $raw, static fn(mixed $v): bool => is_scalar($v) && $v !== ''),
        );
        $chosen = [];
        foreach (array_keys($this->options) as $key) {
            if (in_array((string) $key, $posted, true)) {
                $chosen[] = $key;
            }
        }
        if (count($chosen) < count(array_unique($posted))) {
            return [[], $this->message('in', ['values' => implode(', ', $this->options)])];
        }

        return [$chosen, $this->required && $chosen === [] ? $this->message('required') : null];
    }

    /** @return array{0: mixed, 1: ?string} cleaned value and the error, if any */
    private function read(mixed $raw): array
    {
        if ($this->type === self::TOGGLE) {
            $on = filter_var($raw, FILTER_VALIDATE_BOOLEAN);

            return [$on, $this->required && !$on ? $this->message('required') : null];
        }

        $text = is_scalar($raw) ? trim((string) $raw) : '';
        if ($text === '') {
            return [null, $this->required ? $this->message('required') : null];
        }

        if ($this->type === self::DATE) {
            $parts = preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $text, $m) === 1 ? $m : null;

            return (
                $parts !== null && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                    ? [$text, null]
                    : [null, $this->message('date', ['format' => 'YYYY-MM-DD'])]
            );
        }

        if ($this->type === self::SELECT || $this->type === self::SEGMENT) {
            return (
                array_key_exists($text, $this->options)
                    ? [$text, null]
                    : [null, $this->message('in', ['values' => implode(', ', $this->options)])]
            );
        }

        if ($this->type === self::NUMBER) {
            if (!is_numeric($text)) {
                return [null, $this->message('numeric')];
            }
            if ($this->max !== null && (float) $text > $this->max) {
                return [null, $this->message('max', ['max' => $this->max])];
            }
            if ($this->min !== null && (float) $text < $this->min) {
                return [null, $this->message('min', ['min' => $this->min])];
            }

            return [ctype_digit(ltrim($text, '-')) ? (int) $text : (float) $text, null];
        }

        $max = $this->maxLength() ?? PHP_INT_MAX;

        return mb_strlen($text) > $max ? [null, $this->message('max-str-len', ['max' => $max])] : [$text, null];
    }

    /** The longest text a text field takes; null for a field that is not text. */
    public function maxLength(): ?int
    {
        return isset(self::DEFAULT_MAX[$this->type]) ? $this->max ?? self::DEFAULT_MAX[$this->type] : null;
    }

    /** @param array<string, scalar> $replace */
    private function message(string $rule, array $replace = []): string
    {
        return function_exists('__') ? __('validator.' . $rule, ['attribute' => __($this->label)] + $replace) : $rule;
    }
}
