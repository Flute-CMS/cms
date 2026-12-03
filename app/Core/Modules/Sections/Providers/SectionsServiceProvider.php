<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Modules\Sections\Renderer\ModuleDocumentRenderer;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\AccordionSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ButtonGroupSection;
use Flute\Core\Modules\Sections\Sections\Catalog\CalendarSection;
use Flute\Core\Modules\Sections\Sections\Catalog\CardSection;
use Flute\Core\Modules\Sections\Sections\Catalog\CountdownSection;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\DividerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\EmbedSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\GallerySection;
use Flute\Core\Modules\Sections\Sections\Catalog\GridSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ImageSection;
use Flute\Core\Modules\Sections\Sections\Catalog\LayoutSection;
use Flute\Core\Modules\Sections\Sections\Catalog\LegacyWidgetSection;
use Flute\Core\Modules\Sections\Sections\Catalog\LogosSection;
use Flute\Core\Modules\Sections\Sections\Catalog\PanelSection;
use Flute\Core\Modules\Sections\Sections\Catalog\PricingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RichTextSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SliderSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SpacerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\StackSection;
use Flute\Core\Modules\Sections\Sections\Catalog\StatSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TestimonialsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Services\LegacyBlockConverters;
use Flute\Core\Modules\Sections\Services\SectionRouteBinder;
use Flute\Core\Modules\Sections\Services\SectionsSitemapProvider;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Core\Support\AbstractServiceProvider;

class SectionsServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SectionRegistry::class => \DI\autowire(),
            ZoneRegistry::class => \DI\autowire(),
            ZoneRenderer::class => \DI\autowire(),
            ModuleDocumentRenderer::class => \DI\autowire(),
            LegacyBlockConverters::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        $modulePath = dirname(__DIR__);
        $this->addNamespace('sections', $modulePath . '/Resources/views');
        translation()->loadTranslationsFromDirectory($modulePath . '/Resources/lang');

        /** @var SectionRegistry $registry */
        $registry = $container->get(SectionRegistry::class);
        self::sections($registry);

        /** @var ZoneRegistry $zones */
        $zones = $container->get(ZoneRegistry::class);
        ModuleZones::register('profile', 'sections.zones.owners.profile', $zones);
        ModuleZones::register('servers', 'sections.zones.owners.servers', $zones);
        $zones->declareLate(static function (ZoneRegistry $zones): void {
            try {
                $keys = db()
                    ->select('key')
                    ->from('section_zones')
                    ->run()
                    ->fetchAll(\PDO::FETCH_COLUMN);
                ModuleZones::adopt($keys, $zones);
            } catch (\Throwable $e) {
                logs('sections')->warning('sections.zone_adopt_failed', ['error' => $e->getMessage()]);
            }
        });

        // Section pages are published into the shared sitemap (in-memory registry).
        // /sitemap.xml itself is activated elsewhere, outside this module.
        /** @var SitemapProviderRegistry $sitemapProviders */
        $sitemapProviders = $container->get(SitemapProviderRegistry::class); // @mago-expect analysis:invalid-method-access — DI\Container has no signature for analyzer
        $sitemapProviders->register(new SectionsSitemapProvider());

        // Section routes (public `/{slug}` fallback).
        // Bootstrap order matters: Sections boots right after Wire so `/wire`
        // registers before the single-segment content fallback `/{slug}`.
        /** @var SectionRouteBinder $binder */
        $binder = $container->get(SectionRouteBinder::class);
        /** @var RouterInterface $router */
        $router = $container->get(RouterInterface::class);
        // The «Download» block's upload and signed link, before the `/{slug}` fallback.
        router()->registerAttributeRoutesFromClass(\Flute\Core\Modules\Sections\Downloads\DownloadController::class);
        $binder->register($router);
    }

    /**
     * The core's own section types. The install wizard calls this itself: it lays a
     * starter down before the site counts as installed, when boot() has not run.
     */
    public static function sections(SectionRegistry $registry): void
    {
        // Containers and primitives: without them nesting has nothing to nest
        $registry->register(LayoutSection::class);
        $registry->register(RowSection::class);
        $registry->register(StackSection::class);
        $registry->register(GridSection::class);
        $registry->register(CardSection::class);
        $registry->register(TabsSection::class);
        $registry->register(TabSection::class);
        $registry->register(AccordionSection::class);
        $registry->register(PanelSection::class);
        $registry->register(HeadingSection::class);
        $registry->register(TextSection::class);
        $registry->register(ImageSection::class);
        $registry->register(ButtonGroupSection::class);
        $registry->register(DividerSection::class);
        $registry->register(SpacerSection::class);
        $registry->register(StatSection::class);
        $registry->register(EmbedSection::class);
        $registry->register(HtmlSection::class);
        $registry->register(HeroSection::class);
        $registry->register(RichTextSection::class);
        $registry->register(FeatureCardsSection::class);
        $registry->register(CtaBannerSection::class);
        $registry->register(FaqSection::class);
        $registry->register(SocialsSection::class);
        $registry->register(CalendarSection::class);
        $registry->register(SliderSection::class);
        $registry->register(GallerySection::class);
        $registry->register(CountdownSection::class);
        $registry->register(\Flute\Core\Modules\Sections\Sections\Catalog\DownloadSection::class);
        $registry->register(PricingSection::class);
        $registry->register(TestimonialsSection::class);
        $registry->register(LogosSection::class);
        // Compatibility section for legacy widgets: opaque payload, only the converter creates it
        $registry->register(LegacyWidgetSection::class);
    }
}
