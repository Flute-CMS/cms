<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Onboarding;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Values\MenuItem;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;

/** «Редактировать сайт» in the account menu, for those Studio opens for. */
final class EditSiteMenuItem implements UserMenuItem
{
    public function provide(User $user): ?MenuItem
    {
        return StudioThemeSurface::isEditor()
            ? new MenuItem('studio.launcher.menu', '/?studio=1', 'sl.linear.pen', null, 30)
            : null;
    }
}
