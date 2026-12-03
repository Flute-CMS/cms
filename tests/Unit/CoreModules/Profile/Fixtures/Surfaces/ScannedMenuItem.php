<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Values\MenuItem;
use Flute\Core\Surfaces\Attributes\UserMenuItem as UserMenuItemAttribute;

#[UserMenuItemAttribute]
final class ScannedMenuItem implements UserMenuItem
{
    public function provide(User $user): ?MenuItem
    {
        return null;
    }
}
