<?php

declare(strict_types = 1);

namespace Flute\Core\Http\Exceptions;

use RuntimeException;

/**
 * Thrown when FormRequest validation fails; ExceptionHandler maps it to a 422 response.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, array<int, string>> $errors field => list of messages
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'The given data was invalid.',
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
