<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;
use Flute\Core\Modules\Sections\Support\PageAccess;
use Flute\Core\Services\UserService;

/**
 * One published block rendered for this visitor, addressed like the live fragment (`page/<id>` | `zone/<key>`):
 * only a page that is on the site under its own access rule, never a draft, never a hidden block.
 */
final class FormBlock
{
    public function __construct(
        private readonly SectionRenderer $renderer,
        private readonly ZoneRenderer $zones,
        private readonly ZoneRegistry $registry,
        private readonly UserService $users,
    ) {
    }

    /** @return array{html: string, page: string, url: string}|null */
    public function render(string $kind, string $key, string $block): ?array
    {
        $page = $kind === 'page' ? $this->page($key) : null;
        $document = $kind === 'page' ? $page?->published : $this->zones->published($key);
        $context = new SectionContext(SectionContext::MODE_PUBLIC, document: $kind . '/' . $key);
        $entry = $document === null ? null : self::find($document['sections'] ?? [], $block, $context, 1);

        if ($document === null || $entry === null) {
            return null;
        }

        request()->attributes->set(SectionRenderer::STYLES_ATTRIBUTE, true);
        $html = $this->renderer->render(['sections' => [$entry]] + $document, $context);

        if ($page !== null) {
            $title = $page->published['meta']['title'] ?? '';

            return [
                'html' => $html,
                'page' => is_string($title) && trim($title) !== '' ? trim($title) : $page->name,
                'url' => (string) url('/' . ltrim((string) $page->slug, '/')),
            ];
        }

        $label = $this->registry->get($key)['label'] ?? $key;

        return ['html' => $html, 'page' => (string) __($label), 'url' => (string) url('/')];
    }

    private function page(string $id): ?SectionPage
    {
        if (!ctype_digit($id)) {
            return null;
        }

        $page = PublishedDocuments::page((int) $id);

        return $page instanceof SectionPage
        && is_array($page->published)
        && $page->publishedAt !== null
        && $page->slug !== null
        && PageAccess::of($page, $this->users) === PageAccess::OK
            ? $page
            : null;
    }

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
