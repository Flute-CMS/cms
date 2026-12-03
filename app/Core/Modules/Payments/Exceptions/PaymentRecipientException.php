<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

class PaymentRecipientException extends PaymentValidationException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'recipient');
    }
}
