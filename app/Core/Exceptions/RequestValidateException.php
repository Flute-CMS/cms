<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use Exception;

class RequestValidateException extends Exception
{
    protected array $errors = [];

    public function __construct(array $errors = [])
    {
        $this->errors = $errors;
        parent::__construct('Request validation failed.');
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
