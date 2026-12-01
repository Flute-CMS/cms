<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class PlayerTab
{
    public const GROUP_MONEY = 'money';

    public const GROUP_MODERATION = 'moderation';

    public const GROUP_GAME = 'game';

    public const GROUP_PROGRESS = 'progress';

    public const GROUP_COMMUNITY = 'community';

    /**
     * @param string $group the section of the admin card's rail the tab stands in, one of GROUP_*; any other value lands in "Other"
     * @param string $visibility who sees the tab on the public player page; the admin card shows every tab
     * @param ?int $count how many records the tab holds for this player, shown beside its name on the admin card; 0 folds the tab away with the other empty ones, null = not counted. Keep it to one cheap query
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $icon = '',
        public readonly int $order = 100,
        public readonly string $group = '',
        public readonly string $visibility = Audience::STAFF,
        public readonly ?int $count = null,
    ) {
    }
}
