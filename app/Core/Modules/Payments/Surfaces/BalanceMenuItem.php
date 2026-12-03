<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Values\MenuItem;

/** The balance in the account menu, leading to top-up; absent where the site takes no top-ups. */
final class BalanceMenuItem implements UserMenuItem
{
    public function provide(User $user): ?MenuItem
    {
        if (!payments()->isTopUpAvailable()) {
            return null;
        }

        return new MenuItem(
            'def.balance',
            route('lk'),
            'sl.linear.wallet',
            rtrim(rtrim(number_format(Minor::major(Minor::of((string) $user->balance)), 2, '.', ' '), '0'), '.')
                . "\u{00A0}"
                . config('lk.currency_view'),
            1,
        );
    }
}
