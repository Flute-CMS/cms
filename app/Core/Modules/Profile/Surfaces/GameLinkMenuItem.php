<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Surfaces;

use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Values\MenuItem;

/** "Link a game account" in the account menu, only until one is linked. */
final class GameLinkMenuItem implements UserMenuItem
{
    public function __construct(
        private readonly LinkAccounts $accounts,
    ) {
    }

    public function provide(User $user): ?MenuItem
    {
        if (!config('app.profile_enabled', true) || !$this->accounts->needsLink($user)) {
            return null;
        }

        return new MenuItem('gamelink.profile.menu_link', 'profile/settings?tab=social', 'sl.linear.gamepad', 1, 5);
    }
}
