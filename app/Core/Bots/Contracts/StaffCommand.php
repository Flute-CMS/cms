<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

use Flute\Core\Database\Entities\User;

/** A staff command with no single permission; /help and the Telegram menu show it only to accounts it serves. */
interface StaffCommand
{
    public function availableTo(User $user): bool;
}
