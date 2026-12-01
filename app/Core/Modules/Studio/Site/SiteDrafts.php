<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Revisions\VersionSummary;

/** Where the draft differs from the live site: layers, section pages and zones. */
final class SiteDrafts
{
    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly SiteLayers $layers,
        private readonly ?SectionPageService $pages,
    ) {
    }

    /**
     * What a publish would carry: changes per dirty layer ({@see PendingChanges}), dirty pages and
     * pages never published yet (`new`).
     *
     * @return array{layers: array<string, int>, pages: list<array{id: int, title: string, new: bool, blocks?: int, meta?: bool}>}
     */
    public function pending(): array
    {
        $rows = $this->layers->all();
        $layers = [];

        foreach ($this->layers->dirty() as $layer) {
            $layers[$layer] = PendingChanges::count(
                $layer,
                $rows[$layer]['draft'],
                SitePublisher::draftOf($layer, $rows[$layer]['published']),
            );
        }

        return ['layers' => $layers, 'pages' => $this->dirtyPages()];
    }

    /**
     * Whether the draft preview of a page differs from what is live there: its own draft, a site-wide layer or a
     * zone. Drafts of other pages do not count. `$page` null is a page Studio does not own.
     *
     * @mago-ignore analysis:missing-magic-method,mixed-assignment
     */
    public function differsOn(?int $page): bool
    {
        $pending = $this->pending();

        if (array_sum($pending['layers']) > 0 || in_array($page, array_column($pending['pages'], 'id'), true)) {
            return true;
        }

        foreach (SectionZone::query()->fetchAll() as $zone) {
            if (
                $zone instanceof SectionZone
                && ( $zone->published === null ? ( $zone->draft['sections'] ?? [] ) !== [] : $this->zoneDirty($zone) )
            ) {
                return true;
            }
        }

        return false;
    }

    /** A published zone compared the way pages are: a draft equal after normalising is no change. */
    public function zoneDirty(SectionZone $zone): bool
    {
        return $this->pages?->isDirty($zone) ?? $zone->draft !== $zone->published;
    }

    /**
     * Published pages whose draft differs, plus never-published ones with a slug (not legacy pages handed to the old engine).
     *
     * @return list<array{id: int, title: string, new: bool, blocks?: int, meta?: bool}>
     * @mago-ignore analysis:missing-magic-method,mixed-assignment
     */
    public function dirtyPages(): array
    {
        if ($this->pages === null) {
            return [];
        }

        $out = [];

        foreach (SectionPage::query()->fetchAll() as $page) {
            if (!$page instanceof SectionPage) {
                continue;
            }

            $new = $page->published === null;
            $slug = $page->draft['meta']['slug'] ?? null;
            $publishable = $new
                ? is_string($slug) && $slug !== '' && $page->migrationState !== SectionPage::MIGRATION_ROLLED_BACK
                : $this->pages->isDirty($page);

            if ($publishable) {
                $out[] = ['id' => $page->id, 'title' => $page->name, 'new' => $new] + $this->changed($page);
            }
        }

        return $out;
    }

    /**
     * Blocks the draft changed against the live page, and whether its title / SEO changed.
     *
     * @return array{blocks: int, meta: bool}
     */
    private function changed(SectionPage $page): array
    {
        if (( $page->published ?? [] ) === [] || $this->pages === null) {
            return ['blocks' => 0, 'meta' => false];
        }
        [$draft, $live] = $this->pages->compared($page);

        $meta = ( $draft['meta'] ?? null ) !== ( $live['meta'] ?? null );
        unset($draft['meta'], $live['meta']);

        return ['blocks' => VersionSummary::blocks($draft, $live), 'meta' => $meta];
    }
}
