<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Events;

/**
 * Dispatched before registration validation; listeners may add rules or validate custom fields.
 */
class RegisterValidatingEvent
{
    public const NAME = 'auth.register.validating';

    public array $data;

    /**
     * Validation errors. Key = field name, value = error message.
     */
    public array $errors = [];

    public array $rules = [];

    public bool $stopValidation = false;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function addError(string $field, string $message): self
    {
        $this->errors[$field] = $message;

        return $this;
    }

    public function addRules(string $field, array $rules): self
    {
        $this->rules[$field] = $rules;

        return $this;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function reject(string $message): self
    {
        $this->stopValidation = true;
        $this->errors['_global'] = $message;

        return $this;
    }
}
