<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Assistant;

use Flute\Core\Players\Contracts\AdminNavProvider;
use Flute\Core\Players\Values\NavContribution;

/** «Flute AI» at the top of the panel, for holders of `admin.ai` — the assistant, or its subscription offer. */
final class AssistantNav implements AdminNavProvider
{
    public function navItems(): array
    {
        return [new NavContribution(
            'home',
            'ai',
            'admin.shell.nav.ai',
            'flute.ai',
            AssistantPackage::PATH,
            'admin.ai',
            10,
        )];
    }
}
