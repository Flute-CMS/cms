<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Events;

use Flute\Core\Database\Entities\User;

class UserLoggedInEvent
{
    public const NAME = 'flute.user_logged_in';

    private User $user;

    public function __construct(
        User $user,
        private readonly bool $first = false,
    ) {
        $this->user = $user;
    }

    /** True once per account: the first session it ever opened (an account older than the mark never gets it). */
    public function isFirst(): bool
    {
        return $this->first;
    }

    public function getUser(): User
    {
        return $this->user;
    }
}
