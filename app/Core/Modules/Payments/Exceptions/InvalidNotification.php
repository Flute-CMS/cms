<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

/** The incoming gateway request failed authenticity or format checks; nothing may be applied. */
final class InvalidNotification extends PaymentException
{
}
