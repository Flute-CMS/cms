<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

/** The gateway refused the operation; the message is shown to the payer. */
final class GatewayException extends PaymentException
{
}
