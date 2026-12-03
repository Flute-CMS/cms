<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

/** The gateway must deliver the notification again later; answered with 503. */
final class RetryLater extends PaymentException
{
}
