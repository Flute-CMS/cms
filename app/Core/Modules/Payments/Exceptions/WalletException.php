<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * A refused wallet operation; its message is already translated and safe to show as-is.
 */
class WalletException extends RuntimeException
{
    public static function purchasesBlocked(): self
    {
        return new self(__('wallet.errors.purchases_blocked'));
    }
}
