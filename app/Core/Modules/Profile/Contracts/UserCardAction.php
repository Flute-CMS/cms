<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

interface UserCardAction
{
    /**
     * Null when the action does not apply to this viewer and this user. Asked again
     * right before handle(), so a hidden button is never the only guard.
     */
    public function getAction(User $subject, ?User $viewer): ?QuickAction;

    /** @return mixed an action result, a string to toast, or nothing */
    public function handle(User $subject, FluteRequest $request): mixed;
}
