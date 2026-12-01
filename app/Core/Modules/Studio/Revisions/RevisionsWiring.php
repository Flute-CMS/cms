<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use DI\Container;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Checks\Core\ContrastCheck;
use Flute\Core\Modules\Studio\Checks\Core\ImagesCheck;
use Flute\Core\Modules\Studio\Checks\Core\LinksCheck;
use Flute\Core\Modules\Studio\Checks\Core\SkeletonCheck;
use Flute\Core\Modules\Studio\Checks\Core\TextCheck;
use Flute\Core\Modules\Studio\Checks\PublishChecks;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Http\StudioShareController;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Wire\StudioCheckSurface;
use Flute\Core\Modules\Studio\Wire\StudioShareSurface;
use Flute\Core\Modules\Studio\Wire\StudioVersionsSurface;
use Flute\Core\Wire\WireRegistry;

/**
 * Container definitions and boot of version history and share links, kept out of StudioServiceProvider.
 */
final class RevisionsWiring
{
    /**
     * @return array<string, mixed>
     * @mago-ignore analysis:non-existent-function,mixed-method-access — PHP-DI helpers, vendor is outside the analysed sources
     */
    public static function definitions(): array
    {
        return [
            VersionStore::class => \DI\autowire(),
            ShareLinks::class => \DI\autowire(),
            FrozenView::class => \DI\autowire(),
            // Autowiring keeps the `null` default of an optional parameter: pages and the frozen view are needed.
            SiteVersions::class => \DI\autowire()
                ->constructorParameter('pages', \DI\get(SectionPageService::class))
                ->constructorParameter('blocks', \DI\get(BlockOverrideStore::class))
                ->constructorParameter('skeleton', \DI\get(SkeletonStore::class)),
            SiteView::class => \DI\autowire()->constructorParameter('frozen', \DI\get(FrozenView::class)),
            PublishChecks::class => \DI\autowire(),
            StudioVersionsSurface::class => \DI\autowire(),
            StudioShareSurface::class => \DI\autowire(),
            StudioCheckSurface::class => \DI\autowire(),
        ];
    }

    /** @mago-ignore analysis:mixed-method-access,invalid-method-access,non-existent-class-like,mixed-assignment,mixed-argument — PHP-DI container gets are untyped */
    public static function boot(Container $container): void
    {
        $checks = $container->get(PublishChecks::class);
        $checks->add(new LinksCheck());
        $checks->add(new ImagesCheck());
        $checks->add(new TextCheck());
        $checks->add(new ContrastCheck($container->get(SkinEditor::class), $container->get(SiteLayers::class)));
        $checks->add(
            new SkeletonCheck(
                $container->get(SkeletonStore::class),
                $container->get(FrameSchema::class),
                $container->get(SkeletonLint::class),
                // The draft frame: it is what goes live together with the template.
                static fn(string $key): mixed => $container->get(FrameEditor::class)->state()['values'][$key] ?? null,
            ),
        );

        $wire = $container->get(WireRegistry::class);
        $wire->lazy(StudioVersionsSurface::SURFACE_ID, StudioVersionsSurface::class);
        $wire->lazy(StudioShareSurface::SURFACE_ID, StudioShareSurface::class);
        $wire->lazy(StudioCheckSurface::SURFACE_ID, StudioCheckSurface::class);

        router()->registerAttributeRoutesFromClass(StudioShareController::class);
    }
}
