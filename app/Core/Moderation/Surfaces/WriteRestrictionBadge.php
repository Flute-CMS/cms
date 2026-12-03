<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\Contracts\PreloadsPlayers;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Badge;

/** The restriction as a status of the account: the admin player card and the owner's own profile. */
final class WriteRestrictionBadge implements PlayerHeaderBadge, PreloadsPlayers
{
    public function __construct(
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    public function preload(array $players): void
    {
        $this->restrictions->preload(array_map(
            static fn($user): int => $user->id,
            array_filter(PlayerService::linkedUsers($players)),
        ));
    }

    public function provide(Player $player): ?Badge
    {
        $user = PlayerService::linkedUser($player);
        $rows = $user === null ? [] : $this->restrictions->activeAll($user);
        if ($rows === []) {
            return null;
        }

        $details = [];
        foreach ($rows as $row) {
            $details[] = [
                'title' => $this->restrictions->scopeLabel($row->scope),
                'meta' => $row->reason,
                'until' => WriteRestrictions::untilText($row->until),
            ];
        }

        return new Badge(
            id: 'moderation.write_restricted',
            label: __('moderation.line.label'),
            tone: Badge::TONE_WARNING,
            icon: 'tb.outline.message-off',
            severity: 60,
            visibility: Badge::VISIBILITY_OWNER,
            details: $details,
        );
    }
}
