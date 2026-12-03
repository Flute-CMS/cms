<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

/**
 * Already credited, which is not an error: providers retry until they get a success, so answer it as one.
 */
class InvoiceAlreadyPaidException extends PaymentException
{
}
