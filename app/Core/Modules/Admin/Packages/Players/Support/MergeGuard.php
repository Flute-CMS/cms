<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Flute\Core\Authorization\Actor;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\PlayerAccounts;

/** Moving identities changes the accounts they sign in to, so it needs the right to edit each of them. */
final class MergeGuard
{
    public static function allows(Player ...$players): bool
    {
        foreach ($players as $player) {
            foreach (PlayerAccounts::of($player) as $account) {
                if (!Actor::mayEditAccount($account)) {
                    return false;
                }
            }
        }

        return true;
    }
}
