<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Flute\Core\Database\Entities\User;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Everything that acted as the account has ended and the deletions are committed: a password change or reset,
 * 2FA turned on or off, «end all/other sessions», a block, a deletion. A credential a module keeps for the user
 * (a bot link, a game token) ends in a listener of this event.
 */
final class SignInsRevokedEvent extends Event
{
    public const NAME = 'flute.user.sign_ins_revoked';

    public function __construct(
        public readonly User $user,
    ) {
    }
}
