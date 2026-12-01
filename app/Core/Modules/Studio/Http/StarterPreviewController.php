<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterBuilder;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * A starter's page (`?role=`, default the home page) on this site's own frame and blocks, rendered from the
 * definition; nothing is written. `?look=site` keeps the site's own theme, as an apply without the theme does.
 * Under `/_`, so Studio never injects its chrome here; the gallery shows it scaled in an iframe.
 */
final class StarterPreviewController extends BaseController
{
    public function __construct(
        private readonly StarterCatalog $catalog,
        private readonly StarterSite $site,
        private readonly StarterApplier $applier,
        private readonly SectionRenderer $renderer,
        private readonly SectionRegistry $registry,
    ) {
    }

    #[Route(
        uri: '/_studio/starter/{key}',
        methods: ['GET'],
        name: 'studio.starter.preview',
        where: ['key' => '[a-z0-9-]{1,40}'],
        middleware: ['can:sections.edit'],
    )]
    /** @mago-ignore analysis:mixed-argument,redundant-cast — untyped JSON / container data, narrowed where read */
    public function show(string $key): Response
    {
        $starter = $this->catalog->get($key);

        if ($starter === null) {
            return $this->error(__('studio-kit.starters.missing'), 404);
        }

        $env = StarterBuilder::forStarter($starter, $this->site->environment());
        $env['slugs'] = [];
        $role = (string) request()->query->get('role', 'home');
        $shown = null;

        foreach (StarterBuilder::included($starter, $env) as $page) {
            $env['slugs'][(string) $page['role']] = (string) ( $page['slugs'][0] ?? $page['role'] );
            $shown ??= $page['role'] === $role ? $page : null;
        }

        $html = '';
        if ($shown !== null) {
            $doc = ( new StarterBuilder($this->registry) )->doc($shown, $env);
            $html = $this->renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
        }

        $page = (string) view('sections::page', [
            // A picture of the page: no consent banner or dev toolbar over it.
            'sectionsHtml' =>
                '<style>'
                    . (
                        request()->query->get('look') === 'site'
                            ? ''
                            : $this->css(is_array($starter['theme'] ?? null) ? $starter['theme'] : [])
                    )
                    . '[data-cookie-consent],#flute-devbar{display:none!important}</style>'
                    . $html,
            'pageId' => 0,
            'meta' => ['title' => StarterCatalog::pick($starter['label'] ?? $key, $env['base'])],
        ])->render();

        $response = new Response($page, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, max-age=300');

        return $response;
    }

    /**
     * @mago-ignore analysis:mixed-method-access,mixed-assignment,mixed-argument — container services
     *
     * @mago-ignore analysis:invalid-return-statement,mixed-array-access — untyped JSON / container data, narrowed where read
     */
    private function css(array $theme): string
    {
        $skin = $this->applier->skin($theme);
        $preset = app(PresetRegistry::class)->resolve($skin['base']['preset'] ?? null);
        $values = app(SkinResolver::class)->resolve(
            SkinEditor::CORE,
            $preset->values ?? [],
            [],
            $skin['delta'],
        )['values'];

        return str_replace('</', '<\/', app(SkinCompiler::class)->css($values));
    }
}
