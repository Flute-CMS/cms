<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell;

use DI\Container;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellBalance;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellCopyright;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellCrumbs;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLanguage;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLinks;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLogo;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellNavMenu;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellNotifications;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellProfile;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSearch;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSidebarMenu;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSocials;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellTheme;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellWidgets;

/** Shell blocks are known everywhere: documents are normalized in CLI too. */
final class ShellWiring
{
    public const BLOCKS = [
        ShellLogo::class,
        ShellWidgets::class,
        ShellNavMenu::class,
        ShellNotifications::class,
        ShellProfile::class,
        ShellLanguage::class,
        ShellBalance::class,
        ShellCrumbs::class,
        ShellSidebarMenu::class,
        ShellSearch::class,
        ShellTheme::class,
        ShellSocials::class,
        ShellLinks::class,
        ShellCopyright::class,
    ];

    public static function boot(Container $container): void
    {
        /** @var SectionRegistry $registry */
        $registry = $container->get(SectionRegistry::class);

        foreach (self::BLOCKS as $class) {
            $registry->register($class);
        }
    }
}
