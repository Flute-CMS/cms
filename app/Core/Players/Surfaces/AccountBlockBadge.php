<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Badge;

final class AccountBlockBadge implements PlayerHeaderBadge
{
    public function provide(Player $player): ?Badge
    {
        $user = PlayerService::linkedUser($player);

        if ($user === null || !$user->isBlocked()) {
            return null;
        }

        return new Badge(
            id: 'account.blocked',
            label: __('admin-players.badge.site_blocked'),
            tone: Badge::TONE_DANGER,
            icon: 'sl.bold.lock',
            severity: 100,
        );
    }
}
