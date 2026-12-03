<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Pages;

use Flute\Core\Enums\CosmeticKind;

final class ProfileFrameListPage extends AvatarFrameListPage
{
    protected function kind(): CosmeticKind
    {
        return CosmeticKind::ProfileFrame;
    }
}
