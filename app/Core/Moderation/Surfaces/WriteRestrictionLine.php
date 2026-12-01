<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Profile\Contracts\UserCardLine;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;

/** "May not write until …" in the user's card: for the user and for those who moderate. */
final class WriteRestrictionLine implements UserCardLine
{
    public function __construct(
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    public function provide(User $subject, ?User $viewer): ?CardLine
    {
        if (
            $viewer === null
            || !Audience::isOwner($viewer, $subject)
            && !Actor::fromUser($viewer)->can(WriteRestrictions::VIEW_PERMISSION)
        ) {
            return null;
        }

        $row = $this->restrictions->activeAll($subject)[0] ?? null;

        return $row === null
            ? null
            : new CardLine(
                __('moderation.line.label'),
                $row->until === null
                    ? __('moderation.term.forever')
                    : __('moderation.line.until', ['until' => WriteRestrictions::untilText($row->until)]),
                'tb.outline.message-off',
                order: 15,
            );
    }
}
