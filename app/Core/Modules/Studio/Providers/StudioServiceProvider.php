<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Providers;

use Cycle\Database\DatabaseInterface;
use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Modules\Sections\Recipe\BlockPresetSource;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Studio\Components\ComponentSection;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Content\ContentState;
use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorRegistry;
use Flute\Core\Modules\Studio\Fonts\FontCatalog;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Fonts\FontUploader;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Inserts\InsertInjector;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Inserts\ViewTrail;
use Flute\Core\Modules\Studio\Pickers\PickerCatalog;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Revisions\RevisionsWiring;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;
use Flute\Core\Modules\Studio\Skin\ThemeLooks;
use Flute\Core\Modules\Studio\Starters\StarterFollowUp;
use Flute\Core\Modules\Studio\StudioModule;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Studio\Texts\TranslationKeyRecorder;
use Flute\Core\Modules\Studio\Wire\StudioContentSurface;
use Flute\Core\Modules\Studio\Wire\StudioFrameSurface;
use Flute\Core\Modules\Studio\Wire\StudioInsertsSurface;
use Flute\Core\Modules\Studio\Wire\StudioPickersSurface;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Core\Modules\Studio\Wire\StudioTextsSurface;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Theme\Events\ThemeActivated;
use Flute\Core\Wire\WireRegistry;

class StudioServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        // Set before any provider boots: the theme is resolved while the template is built.
        \Flute\Core\Theme\ThemePreview::scopeTo(\Flute\Core\Modules\Studio\Themes\CanvasScope::accepts(...));

        $containerBuilder->addDefinitions([
            LayerJournal::class => \DI\autowire()->constructorParameter('db', \DI\get(DatabaseInterface::class)),
            // Autowiring keeps the `null` default of an optional parameter: undo needs the journal.
            // @mago-expect analysis:mixed-method-access — PHP-DI autowire() is untyped
            SiteLayers::class => \DI\autowire()->constructorParameter('journal', \DI\get(LayerJournal::class)),
            SkeletonHealth::class => \DI\autowire(),
            // Autowiring keeps the `null` default of an optional parameter.
            SitePublisher::class => \DI\autowire()->constructorParameter('health', \DI\get(SkeletonHealth::class)),
            SiteView::class => \DI\autowire(),
            DecorRegistry::class => \DI\autowire(),
            DecorInstaller::class => \DI\autowire(),
            PresetRegistry::class => \DI\autowire(),
            BlockPresetSource::class => \DI\get(PresetRegistry::class),
            \Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer::class => \DI\autowire(),
            \Flute\Core\Modules\Sections\Renderer\BlockOverrides::class => \DI\get(\Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer::class),
            \Flute\Core\Modules\Studio\Overrides\BlockOverrideStore::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Overrides\VariantUsage::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Wire\StudioBlocksSurface::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Wire\StudioSkeletonSurface::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Scripts\SiteScript::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Wire\StudioScriptsSurface::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Wire\StudioPagesSurface::class => \DI\autowire(),
            FontRegistry::class => \DI\autowire(),
            FontUploader::class => \DI\autowire(),
            FontCatalog::class => \DI\autowire(),
            SkinEditor::class => \DI\autowire(),
            SkinPublisher::class => \DI\autowire(),
            FrameSchema::class => \DI\autowire(),
            FrameEditor::class => \DI\autowire(),
            SkeletonRenderer::class => \DI\factory(
                static fn(
                    FrameSchema $frame,
                    SiteView $view,
                    SkeletonHealth $health,
                ): SkeletonRenderer => new SkeletonRenderer(
                    $frame,
                    static function (string $theme) use ($view): ?array {
                        // The layer can arrive without the store (journal, versions): only a well-formed entry paints.
                        $layer = $view->current()->layer(SkeletonStore::LAYER);
                        $entry = is_array($layer) ? $layer[$theme] ?? null : null;

                        return (
                            is_array($entry) && is_string($entry['template'] ?? null)
                                ? [
                                    'template' => $entry['template'],
                                    'css' => is_string($entry['css'] ?? null) ? $entry['css'] : '',
                                    'label' => is_string($entry['label'] ?? null) ? $entry['label'] : '',
                                ]
                                : null
                        );
                    },
                    $health,
                ),
            ),
            StudioThemeSurface::class => \DI\autowire(),
            StudioContentSurface::class => \DI\autowire(),
            StudioFrameSurface::class => \DI\autowire(),
            StudioSiteSurface::class => \DI\autowire(),
            TextOverrides::class => \DI\autowire(),
            StudioTextsSurface::class => \DI\autowire(),
            TranslationKeyRecorder::class => \DI\autowire(),
            InsertStore::class => \DI\autowire(),
            InsertInjector::class => \DI\autowire(),
            ViewTrail::class => \DI\autowire(),
            StudioInsertsSurface::class => \DI\autowire(),
            PickerCatalog::class => \DI\autowire(),
            StudioPickersSurface::class => \DI\autowire(),
            BlockCatalog::class => \DI\autowire(),
            ContentState::class => \DI\autowire(),
            ContentEditor::class => \DI\autowire(),
            ComponentStore::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Themes\ThemeSwitch::class => \DI\autowire(),
            \Flute\Core\Modules\Studio\Wire\StudioThemesSurface::class => \DI\autowire(),
        ]);
        $containerBuilder->addDefinitions(RevisionsWiring::definitions());
        // @mago-expect analysis:invalid-method-access — PHP-DI ContainerBuilder is vendor, outside the analysed sources
        $containerBuilder->addDefinitions(\Flute\Core\Modules\Studio\SiteKit\SiteKitWiring::definitions());
    }

    public function boot(Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        $this->addNamespace(StudioModule::VIEWS_NAMESPACE, StudioModule::path('Resources/views'));
        translation()->loadTranslationsFromDirectory(StudioModule::path('Resources/lang'));

        translation()->overrideWith($container->get(TextOverrides::class)->forLocale(...));
        // Authored components render on the site too, and documents are normalized in CLI: always known.
        $container->get(SectionRegistry::class)->register(ComponentSection::class);
        \Flute\Core\Modules\Studio\Shell\ShellWiring::boot($container);
        \Flute\Core\Modules\Studio\Components\Data\CoreSources::register($container->get(\Flute\Core\Surfaces\SurfaceRegistry::class));
        StarterFollowUp::listen();

        if (is_cli()) {
            return;
        }

        // Zones follow the page: a sticky preview and a share link of the live draft show their drafts too.
        \Flute\Core\Modules\Sections\Renderer\ZoneRenderer::showDraftsWhen(static function (bool $editor): string {
            if ($editor && StudioInjector::modeOf(StudioInjector::requested()) !== '') {
                return \Flute\Core\Modules\Sections\Renderer\ZoneRenderer::DRAFT_PREVIEW;
            }

            // A pinned version stores no zones: only the link to the live draft.
            $site = app(SiteView::class)->current();

            return $site instanceof \Flute\Core\Modules\Studio\Revisions\FrozenSite
            && $site->shared
            && $site->versionId === 0
                ? \Flute\Core\Modules\Sections\Renderer\ZoneRenderer::DRAFT_SHARED
                : '';
        });

        $registry = $container->get(WireRegistry::class);
        $registry->lazy(StudioThemeSurface::SURFACE_ID, StudioThemeSurface::class);
        $registry->lazy(StudioContentSurface::SURFACE_ID, StudioContentSurface::class);
        $registry->lazy(StudioFrameSurface::SURFACE_ID, StudioFrameSurface::class);
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioBlocksSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioBlocksSurface::class,
        );
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioSkeletonSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioSkeletonSurface::class,
        );
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioScriptsSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioScriptsSurface::class,
        );
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioPagesSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioPagesSurface::class,
        );
        $registry->lazy(StudioTextsSurface::SURFACE_ID, StudioTextsSurface::class);
        // @mago-expect analysis:mixed-method-access — same container call as the four lines above
        $registry->lazy(StudioSiteSurface::SURFACE_ID, StudioSiteSurface::class);
        // @mago-expect analysis:invalid-method-access,mixed-method-access — same container call as above
        $registry->lazy(StudioPickersSurface::SURFACE_ID, StudioPickersSurface::class);
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioCommentsSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioCommentsSurface::class,
        );
        // @mago-expect analysis:invalid-method-access — same container call as above
        $registry->lazy(
            \Flute\Core\Modules\Studio\Wire\StudioThemesSurface::SURFACE_ID,
            \Flute\Core\Modules\Studio\Wire\StudioThemesSurface::class,
        );
        notification_templates()->registerProvider(new \Flute\Core\Modules\Studio\Comments\CommentNotifications());
        \Flute\Core\Markdown\Mentions::notifiedBy(\Flute\Core\Modules\Studio\Comments\CommentStore::NOTIFY);
        \Flute\Core\Modules\Studio\Components\Forms\FormsWiring::boot();
        RevisionsWiring::boot($container);
        \Flute\Core\Modules\Studio\SiteKit\SiteKitWiring::boot($container);
        \Flute\Core\Modules\Studio\Onboarding\OnboardingWiring::boot($container);

        events()->addListener(ResponseEvent::NAME, [StudioInjector::class, 'onResponse'], StudioInjector::PRIORITY);
        events()->addListener(ThemeActivated::NAME, static fn(ThemeActivated $event) => $container->get(ThemeLooks::class)->onActivated(
            $event,
        ));
        $this->bootInserts($container);
    }

    /** @mago-ignore analysis:invalid-method-access,non-existent-class-like */
    private function bootInserts(Container $container): void
    {
        $container->get(WireRegistry::class)->lazy(StudioInsertsSurface::SURFACE_ID, StudioInsertsSurface::class);
        events()->addListener(ResponseEvent::NAME, [InsertInjector::class, 'onResponse'], InsertInjector::PRIORITY);
        // Built at boot so a worker keeps one trail: it hooks the Blade instance that outlives the request.
        $container->get(ViewTrail::class);
    }

    /**
     * View names cost a composer call per render, so they are recorded only
     * when a published `view:` insert needs them, or inside the Studio canvas
     * (which also stamps view roots for the picker — editors only).
     *
     * @mago-ignore analysis:mixed-method-access,mixed-argument,mixed-assignment,invalid-method-access,non-existent-class-like
     */
    private function bootViewTrail(Container $container): void
    {
        $request = request();

        if (StudioInjector::skipped($request->getPathInfo() ?: '/')) {
            return;
        }

        $trail = $container->get(ViewTrail::class);
        $canvas = StudioInjector::modeOf(StudioInjector::requested()) === StudioInjector::CANVAS;

        if ($canvas) {
            $trail->install(
                template()->getBlade(),
                static fn(): bool => (
                    !StudioInjector::skipped(request()->getPathInfo() ?: '/')
                    && StudioInjector::modeOf(StudioInjector::requested()) === StudioInjector::CANVAS
                    && StudioThemeSurface::isEditor()
                ),
            );

            return;
        }

        $layer = ( new PublishedSite($container->get(SiteLayers::class)) )->layer(InsertStore::LAYER);

        foreach (InsertStore::clean($layer) as $insert) {
            if (str_starts_with($insert['scope'], 'view:')) {
                $trail->install(template()->getBlade());

                return;
            }
        }
    }

    /**
     * The key recorder listens only on a canvas request and gates itself on the editor; a worker's
     * translator outlives the request, so every other request clears it.
     *
     * @mago-ignore analysis:mixed-method-access,no-value,invalid-method-access,non-existent-class-like
     */
    public function bootRequest(Container $container): void
    {
        if (is_cli() || !is_installed()) {
            return;
        }

        // The active theme and the language belong to the request: a worker's registry keeps the boot one's.
        $zones = $container->get(ZoneRegistry::class);
        $zones->forget(FrameSchema::ZONE_OWNER);
        $container->get(FrameSchema::class)->registerZones($zones);

        $this->bootViewTrail($container);
        if (is_admin_path()) {
            $container->get(StarterFollowUp::class)->onAdminRequest();
        }
        translation()->observeWith(
            StudioInjector::modeOf(StudioInjector::requested()) === StudioInjector::CANVAS
                ? $container->get(TranslationKeyRecorder::class)->record(...)
                : null,
        );
    }
}
