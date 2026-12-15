<?php

declare(strict_types = 1);

namespace Flute\Core\Validator;

use Generator;
use Illuminate\Support\Arr;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

class FluteValidator
{
    public const WILD = '*';

    /**
     * @var array Associative array of rules (rule name => callable)
     */
    protected array $rules = [];

    /**
     * @var array Associative array of messages (rules and attributes)
     */
    protected array $messages = [];

    /**
     * @var array Custom messages for fields
     */
    protected array $customMessages = [];

    /**
     * @var MessageBag Object to store errors
     */
    protected MessageBag $errors;

    /**
     * @var string Prefix for attributes
     */
    protected string $prefix = '';

    public function __construct()
    {
        $this->reset();
    }

    /**
     * @param string   $name     The name of the rule
     * @param callable $callable The handler function for the rule
     */
    public function addRule(string $name, callable $callable): self
    {
        $this->rules[$name] = $callable;

        return $this;
    }

    public function reset(): self
    {
        $this->rules = [];
        $this->clearErrors();

        FluteValidate::addRuleSet($this);

        return $this;
    }

    public function clearErrors(): self
    {
        $this->errors = new MessageBag();

        return $this;
    }

    public function hasErrors(): bool
    {
        return !$this->errors->isEmpty();
    }

    public function getErrors(): MessageBag
    {
        return $this->errors;
    }

    /**
     * @param array|object      $values    The data to validate
     * @param array             $ruleSet   The set of validation rules
     * @param array             $messages  Custom messages for validation
     * @param string|null       $prefix    Optional prefix for attribute names
     */
    public function validate($values, array $ruleSet, array $messages = [], ?string $prefix = null): bool
    {
        $this->clearErrors();
        $this->customMessages = $messages;

        if (empty($ruleSet)) {
            $this->customMessages = [];

            return true;
        }

        $originalPrefix = $this->prefix;
        if ($prefix !== null) {
            $this->prefix .= $prefix . '.';
        }

        try {
            foreach ($ruleSet as $pattern => $rules) {
                $pattern = (string) $pattern;
                $rules = is_string($rules) ? explode('|', $rules) : $rules;

                // `nullable`: a null/absent value passes every other rule (type rules
                // like integer/string would otherwise reject it).
                if (in_array('nullable', $rules, true) && $this->allNull($values, $pattern)) {
                    continue;
                }

                foreach ($rules as $rule) {
                    [$ruleName, $parameters] = array_pad(explode(':', $rule, 2), 2, '');
                    $parameters = array_map('trim', explode(',', $parameters));

                    if (!Arr::exists($this->rules, $ruleName)) {
                        if ($ruleName !== '') {
                            $this->unknownRule($ruleName);
                        }

                        continue;
                    }

                    call_user_func($this->rules[$ruleName], $this, $values, $pattern, $ruleName, $parameters);
                }
            }
        } finally {
            $this->prefix = $originalPrefix;
            $this->customMessages = [];
        }

        $this->flashErrors();

        return !$this->hasErrors();
    }

    /** A misspelled or missing rule used to pass silently; a developer hears of it at once, a live site in the log. */
    public function unknownRule(string $name): void
    {
        static $logged = [];

        if (is_debug()) {
            throw new \InvalidArgumentException("Unknown validation rule '{$name}'.");
        }

        if (!isset($logged[$name])) {
            $logged[$name] = true;
            logs()->warning("Unknown validation rule '{$name}' was skipped.");
        }
    }

    /**
     * Adds an error message to the validator.
     *
     * @param string $attribute    The attribute name
     * @param string $rule         The validation rule that failed
     * @param array  $replacements Replacement values for the message
     * @param ?string $field       The field the error is shown on, when it is not the checked attribute
     */
    public function addError(string $attribute, string $rule, array $replacements = [], ?string $field = null): void
    {
        $attributeKey = $this->prefix . $attribute;
        $customMessage = $this->getCustomMessage($attributeKey, $rule);

        $message = $customMessage ?? __('validator.' . ( $rule ?: $attribute ));

        $replacements = array_merge([':attribute' => $attribute], $replacements);

        foreach ([':attribute', ':field', ':confirmation_field'] as $named) {
            if (is_string($replacements[$named] ?? null) && str_contains($message, $named)) {
                $replacements[$named] = $this->prettyAttribute($replacements[$named]);
            }
        }

        foreach ($replacements as $search => $replace) {
            if (str_starts_with($search, ':')) {
                $message = str_replace($search, (string) $replace, $message);
            } elseif (str_starts_with($search, '!') && $replace) {
                $pattern = substr($search, 1);
                $replacement = substr((string) $replace, -1) !== self::WILD ? '$1' : '$2';
                $message = preg_replace('/' . preg_quote($pattern, '/') . '/', $replacement, $message);
            } else {
                $message = str_replace($search, (string) $replace, $message);
            }
        }

        $this->errors->add($field === null ? $attributeKey : $this->prefix . $field, $message);
    }

    /**
     * @return Generator<string, mixed>
     */
    public static function getValues(mixed $array, string $pattern): Generator
    {
        foreach (DotPattern::collate($array, $pattern, static::WILD) as $attribute => $value) {
            yield (string) $attribute => $value;
        }
    }

    private function allNull(mixed $values, string $pattern): bool
    {
        if (!is_array($values)) {
            return false;
        }

        foreach (self::getValues($values, $pattern) as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Retrieves the first value that matches the given pattern.
     *
     * @param array  $array   The data array
     * @param string $pattern The pattern to match
     * @return mixed|null The first matching value or null
     */
    public static function getValue(array $array, string $pattern)
    {
        $imploded = Arr::dot($array);
        $regexPattern = '/^' . str_replace(self::WILD, '\d+', preg_quote($pattern, '/')) . '$/';

        foreach ($imploded as $attribute => $value) {
            if (preg_match($regexPattern, (string) $attribute)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Optionally flashes errors to a view or session.
     * This method can be customized or removed based on usage requirements.
     */
    public function flashErrors(): void
    {
        $viewErrorBag = new ViewErrorBag();
        $viewErrorBag->put('default', $this->errors);

        template()->addGlobal('errors', $viewErrorBag);
    }

    /**
     * Retrieves a custom message for a specific attribute and rule.
     *
     * @param string $attribute The attribute name
     * @param string $rule      The validation rule
     */
    protected function getCustomMessage(string $attribute, string $rule): ?string
    {
        $keys = [
            "{$attribute}.{$rule}",
            $attribute,
            $rule,
        ];

        foreach ($keys as $key) {
            if (isset($this->customMessages[$key])) {
                return $this->customMessages[$key];
            }
        }

        return null;
    }

    /**
     * Formats the attribute name to a more readable form.
     *
     * @param string $attribute The attribute name
     */
    protected function prettyAttribute(string $attribute): string
    {
        $segments = explode('.', $attribute);
        $key = 'validator.attributes.' . end($segments);
        $label = function_exists('__') ? __($key) : $key;

        return $label !== $key ? $label : ucwords(str_replace(['_', '-'], ' ', $attribute));
    }
}
