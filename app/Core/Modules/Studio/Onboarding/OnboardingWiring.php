<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Onboarding;

use DI\Container;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;

/** Hint state over the wire and the account-menu way into the editor. */
final class OnboardingWiring
{
    /** @mago-ignore analysis:mixed-method-access,invalid-method-access */
    public static function boot(Container $container): void
    {
        $container->get(WireRegistry::class)->lazy(StudioHintsSurface::SURFACE_ID, StudioHintsSurface::class);
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::USER_MENU_ITEM, EditSiteMenuItem::class);
    }
}
