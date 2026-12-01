<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Support;

use Flute\Admin\Packages\Navigation\Support\ClearsNavbarCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\PageMeta;
use Throwable;

/**
 * The pages of the site as the admin list writes them: a new one from a title, an address and, when text is given,
 * one text block published at once; an old one removed.
 */
final class SitePages
{
    use ClearsNavbarCache;

    public const SLUG = '/^[a-z0-9][a-z0-9-]{0,62}$/';

    public function __construct(
        private readonly SectionPageService $pages,
        private readonly SlugMap $slugs,
    ) {
    }

    /** A page of the site, published or still a draft, already answers at this address. */
    public function taken(string $slug): bool
    {
        return $this->slugs->resolve($slug) !== null || $this->slugs->draftOnly($slug) !== null;
    }

    /** Without text the page stays a draft: an empty page is not shown to visitors. */
    public function create(string $title, string $slug, string $html): SectionPage
    {
        $page = $this->pages->create($title);

        try {
            $doc = $page->draft;
            $doc['meta']['slug'] = $slug;
            if ($html !== '') {
                if (!str_contains($html, '<h1')) {
                    $html = '<h1>' . htmlspecialchars($title, ENT_QUOTES) . '</h1>' . $html;
                }
                $doc['sections'][] = [
                    'id' => 's_' . bin2hex(random_bytes(4)),
                    'type' => 'rich-text',
                    'variant' => 'default',
                    'settings' => ['content' => $html],
                ];
            }

            $revision = $this->pages->saveDraft($page->id, $doc, $page->revision);
            if ($html !== '') {
                $this->pages->publish($page->id, $revision);
            }
        } catch (Throwable $e) {
            $page->delete();

            throw $e;
        } finally {
            $this->slugs->invalidate();
        }

        return $page;
    }

    /**
     * False when the page is gone, is the home page, or changed while the list was open.
     *
     * @param ?int $revision the revision the person saw; null takes the stored one
     */
    public function delete(int $id, ?int $revision = null): bool
    {
        $page = SectionPage::findByPK($id);
        if (!$page instanceof SectionPage || $page->slug === ReservedSlugRegistry::HOME) {
            return false;
        }

        try {
            $this->pages->delete($id, $revision ?? $page->revision);
        } catch (StaleRevisionException) {
            return false;
        }

        ( new ContentAuditRecorder() )->sitePage('admin.page.deleted', $page);
        $this->slugs->invalidate();
        // A link another page or a module route answers at stays.
        $slug = self::address($page);
        if ($this->slugs->resolve($slug) === null && !app(ReservedSlugRegistry::class)->isReserved($slug)) {
            $this->dropFromMenu($slug);
        }

        return true;
    }

    /** A menu link to a page that is gone would lead nowhere; one that holds a submenu stays for the owner to repoint. */
    private function dropFromMenu(string $slug): void
    {
        $url = self::menuUrl($slug);
        if ($url === null) {
            return;
        }

        $dropped = false;
        foreach (NavbarItem::query()->where('url', $url)->load('children')->fetchAll() as $item) {
            if ($item->children === []) {
                $item->delete();
                $dropped = true;
            }
        }
        if ($dropped) {
            $this->clearNavbarCache();
        }
    }

    /** A never-published page has its address only in the draft, and the menu may already link to it. */
    public static function address(SectionPage $page): string
    {
        return (string) ( $page->slug ?? PageMeta::slugOf($page->draft) );
    }

    /** The menu link of a page address; none for an empty one, whose `/` is the home page and not this page. */
    public static function menuUrl(string $slug): ?string
    {
        $slug = trim($slug, " \t\n\r\0\x0B/");

        return $slug === '' ? null : '/' . $slug;
    }

    public function addToMenu(string $title, string $slug): void
    {
        $item = new NavbarItem();
        $item->title = $title;
        $item->url = '/' . $slug;
        $item->position = NavbarItem::nextPosition();
        $item->saveOrFail();

        $this->clearNavbarCache();
    }
}
