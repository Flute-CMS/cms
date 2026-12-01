<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * An account is about to be soft-deleted: listeners undo what lives outside the site while it still reads as live.
 * A listener that throws stops the deletion.
 */
final class UserDeletingEvent extends Event
{
    public const NAME = 'flute.user.deleting';

    public function __construct(
        public readonly User $user,
    ) {
    }
}
