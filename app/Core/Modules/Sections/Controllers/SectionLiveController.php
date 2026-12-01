<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Controllers;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Renderer\LiveRefresh;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;
use Flute\Core\Modules\Sections\Support\PageAccess;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Services\UserService;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * One published block, re-rendered for the polling a `data-lx-live` block asks for (LiveRefresh).
 * Published content only, under the page's own access rule; anything that is not such a block is a 404.
 */
final class SectionLiveController extends BaseController
{
    public function __construct(
        private readonly SectionRenderer $renderer,
        private readonly ZoneRenderer $zones,
        private readonly UserService $users,
    ) {
    }

    /** @mago-ignore analysis:non-existent-class — Symfony HttpFoundation sits outside the analysed sources */
    #[Route(
        uri: LiveRefresh::ROUTE . '/{kind}/{key}/{block}',
        methods: ['GET'],
        name: 'sections.live',
        where: ['kind' => 'page|zone', 'key' => '[a-z0-9.-]{1,80}', 'block' => '[A-Za-z0-9_-]{1,40}'],
        middleware: ['throttle:ip,240,60'],
    )]
    public function show(string $kind, string $key, string $block): Response
    {
        $document = $kind === 'page' ? $this->page($key) : $this->zones->published($key);
        $context = new SectionContext(SectionContext::MODE_PUBLIC, document: $kind . '/' . $key);
        $entry = $document === null ? null : self::find($document['sections'] ?? [], $block, $context, 1);

        if ($entry === null) {
            return self::gone();
        }

        // The page already has the stylesheets; the fragment is the block alone.
        request()->attributes->set(SectionRenderer::STYLES_ATTRIBUTE, true);
        $html = $this->renderer->render(['sections' => [$entry]] + $document, $context);

        if (
            $html !== ''
            && !str_contains($html, ' hx-get="' . LiveRefresh::ROUTE . '/' . $kind . '/' . $key . '/' . $block . '"')
        ) {
            return self::gone();
        }

        // 204: htmx keeps what is on screen when the block renders nothing for this visitor.
        return new Response($html, $html === '' ? 204 : 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            // Not for the anonymous page cache: its 30 s would outlast a 10 s block.
            'Cache-Control' => 'no-store',
        ]);
    }

    /** A 404 would be polled for the life of the tab: 286 ends the polling, `none` keeps what is on screen. */
    private static function gone(): Response
    {
        return request()->headers->has('HX-Request') ? new Response('', 286, [
                'HX-Reswap' => 'none',
            ]) : new Response('', 404);
    }

    private function page(string $id): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }

        $page = PublishedDocuments::page((int) $id);

        // The same three the slug map asks for: a page taken off the site has no address, so neither do its blocks.
        return $page instanceof SectionPage
        && is_array($page->published)
        && $page->publishedAt !== null
        && $page->slug !== null
        && PageAccess::of($page, $this->users) === PageAccess::OK
            ? $page->published
            : null;
    }

    /** The block by id, unless it or a container above it is hidden from this visitor. */
    private static function find(mixed $nodes, string $id, SectionContext $context, int $depth): ?array
    {
        if (!is_array($nodes) || $depth > DocumentNormalizer::MAX_DEPTH) {
            return null;
        }

        foreach ($nodes as $entry) { // @mago-expect analysis:mixed-assignment — raw snapshot document
            if (!is_array($entry) || !empty($entry['hidden']) || !SectionRenderer::visible($entry, $context)) {
                continue;
            }

            $found = ( $entry['id'] ?? null ) === $id
                ? $entry
                : self::find(TreePath::childrenOf($entry), $id, $context, $depth + 1);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
