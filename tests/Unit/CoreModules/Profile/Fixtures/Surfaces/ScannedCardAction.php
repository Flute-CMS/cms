<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Attributes\UserCardAction as UserCardActionAttribute;

#[UserCardActionAttribute]
final class ScannedCardAction implements UserCardAction
{
    public function getAction(User $subject, ?User $viewer): ?QuickAction
    {
        return null;
    }

    public function handle(User $subject, FluteRequest $request): mixed
    {
        return null;
    }
}
