<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Database\Entities\User;

/** A balance of the account besides the site's own (a currency of a module), shown by the bots' `/balance`. */
interface WalletBalance
{
    /** @return ?array{label: string, value: string} null = nothing to show for this account */
    public function balance(User $user): ?array;
}
