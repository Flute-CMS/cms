<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Controllers;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Document\PageSeo;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Sections\Support\PageAccess;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Revisions\FrozenSite;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

class SectionPageController extends BaseController
{
    public function __construct(
        private readonly SlugMap $slugMap,
        private readonly SectionRenderer $renderer,
        private readonly SectionRegistry $registry,
    ) {
    }

    public function show(string $slug): Response
    {
        /** @var \Flute\Core\Services\UserService $users */
        $users = app(\Flute\Core\Services\UserService::class);

        // A never-published page opens only for an editor inside Studio (its draft, never cached, never indexed).
        $draftOnly = StudioInjector::modeOf(StudioInjector::requested()) !== '' && $users->can('sections.edit')
            ? $this->slugMap->draftOnly($slug)
            : null;
        $pageId = $this->slugMap->resolve($slug) ?? $draftOnly;
        if ($pageId === null) {
            return $this->error(__('sections.not_found'), 404);
        }

        // A visitor is served the stored row; Studio and a never-published page read the table, drafts included.
        $page =
            $draftOnly === null && StudioInjector::modeOf(StudioInjector::requested()) === ''
                ? PublishedDocuments::page($pageId)
                : SectionPage::query()->where('id', $pageId)->fetchOne();
        if (!$page instanceof SectionPage || $page->published === null && $draftOnly === null) {
            return $this->error(__('sections.not_found'), 404);
        }

        $access = PageAccess::of($page, $users);
        if ($access === PageAccess::LOGIN) {
            // (string): url() returns UrlSupport
            // @mago-expect analysis:invalid-return-statement — RedirectResponse extends Symfony RedirectResponse; false analyzer index
            return redirect((string) url(route('login')));
        }
        if ($access !== PageAccess::OK) {
            return $this->errors()->forbidden(__('def.access_denied'));
        }

        // The draft inside Studio and in a draft preview that follows the editor from page to page.
        // A stored version or a shared draft (Studio FrozenView) brings its own document, read-only.
        $site = app(SiteView::class)->current();
        $frozen = $site instanceof FrozenSite ? $site->page($page->id) : null;
        $editing =
            $frozen === null
            && StudioInjector::modeOf(StudioInjector::requested()) !== ''
            && $users->can('sections.edit');
        $document = $frozen ?? ( $editing ? $page->draft : $page->published );
        $context = new SectionContext(
            $editing ? SectionContext::MODE_PREVIEW : SectionContext::MODE_PUBLIC,
            document: $frozen === null ? 'page/' . $page->id : null,
        );
        $locale = DocumentTranslations::localeFor($context);
        $pageLanguages = PageSeo::languages($document ?? [], $this->registry, $locale);
        // Localized here, not only in render(): the title and SEO in <head> follow the language too.
        $document = DocumentTranslations::localize($document ?? [], $locale, $this->registry);

        $html = $this->renderer->render($document, $context);

        // Only preload the leading hero when its asset actually survived visibility and template overrides.
        $first = $document['sections'][0] ?? null;
        $leadImage = null;
        if (!$editing && ( $first['type'] ?? '' ) === 'hero' && !empty($first['settings']['image'])) {
            $image = asset((string) $first['settings']['image']);
            if (
                $image !== ''
                && str_contains($html, 'data-fs-id="' . $first['id'] . '"')
                && str_contains($html, e($image))
            ) {
                $leadImage = $image;
            }
        }

        // Page CSS is validated on write and re-checked here: a snapshot can reach the DB around the normalizer.
        $pageCss = CustomCssSanitizer::rendered(
            (string) ( $document['meta']['css'] ?? '' ),
            CustomCssSanitizer::MAX_PAGE,
            memo: !$context->isPreview(),
        );
        if ($pageCss !== '') {
            $html = '<style data-fs-page-css>' . $pageCss . '</style>' . $html;
        }
        $themed = (string) view('sections::page', [
            'sectionsHtml' => $html,
            'pageLanguages' => $pageLanguages,
            'leadImage' => $leadImage,
            'pageId' => $page->id,
            'revision' => $editing ? $page->revision : null,
            'meta' => is_array($document['meta'] ?? null) ? $document['meta'] : [],
        ])->render();

        $response = new Response($themed, 200, ['Content-Type' => 'text/html; charset=UTF-8']);

        if ($editing) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
