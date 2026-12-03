<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Database\Support\LoadedRecords;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\ModuleDocuments;
use Flute\Core\Modules\Sections\Sections\ZoneSeeds;

/**
 * All mutators use SQL CAS (UPDATE … SET revision = revision + 1 WHERE id = ?
 * AND revision = ?): two requests cannot both pass the check;
 * affected rows = 0 means conflict. revision versions the WHOLE row.
 */
final class SectionPageService
{
    public function __construct(
        private readonly DocumentNormalizer $normalizer,
        private readonly SlugMap $slugMap,
        private readonly ReservedSlugRegistry $reserved,
    ) {
    }

    public function create(string $name): SectionPage
    {
        $page = new SectionPage();
        $page->name = mb_substr(trim($name), 0, 190);
        $page->draft = [
            'version' => 1,
            'meta' => ['title' => $page->name, 'slug' => null, 'seo' => ['description' => '']],
            'sections' => [],
        ];
        $page->saveOrFail();

        return $page;
    }

    /**
     * @param ?string $name internal name — updated in the SAME CAS statement as draft
     *                      (cannot half-save)
     * @return int new revision
     */
    public function saveDraft(int $pageId, array $doc, int $expectedRevision, ?string $name = null): int
    {
        $clean = $this->normalizer->normalize($doc);
        $this->guardHtml('section_pages', ['id' => $pageId, 'revision' => $expectedRevision], $clean);

        return $this->writeDraft($pageId, $clean, $expectedRevision, $name);
    }

    /**
     * Back to a document this page itself held before (a starter's rollback): its HTML code is not new
     * to the page, so the HTML guard does not apply. Never with a document that came from a request.
     *
     * @return int new revision
     */
    public function revertDraft(int $pageId, array $doc, int $expectedRevision): int
    {
        return $this->writeDraft($pageId, $this->normalizer->normalize($doc), $expectedRevision, null);
    }

    private function writeDraft(int $pageId, array $clean, int $expectedRevision, ?string $name): int
    {
        $slug = $clean['meta']['slug'];
        if ($slug !== null) {
            $this->assertSlugUsable($slug, $pageId); // conflict visible before publish
        }

        $values = [
            'draft' => $this->encode($clean),
            'revision' => new Fragment('revision + 1'),
        ];
        if ($name !== null) {
            $values['name'] = mb_substr(trim($name), 0, 190);
        }

        $this->cas($pageId, $expectedRevision, $values);

        return $expectedRevision + 1;
    }

    /** @return int new revision */
    public function publish(int $pageId, int $expectedRevision): int
    {
        $page = SectionPage::query()->where('id', $pageId)->fetchOne();
        if ($page === null) {
            throw new StaleRevisionException(); // same as saveDraft/unpublish/discard
        }

        // belt: publish what is actually in draft, and it must validate
        $clean = $this->normalizer->normalize($page->draft);
        self::guardPublish($page->published, $clean);
        $slug = $clean['meta']['slug'];
        if ($slug === null) {
            throw SectionDocumentException::of(['meta.slug' => 'required_for_publish']);
        }
        $this->assertSlugUsable($slug, $pageId);

        // SET published = draft — server column-to-column copy: CAS ensures
        // we copy the exact draft the client saw
        // The check above and this write race another publish of the same slug: the unique index decides.
        try {
            $this->cas($pageId, $expectedRevision, [
                'published' => new Fragment('draft'),
                'slug' => $slug,
                'published_at' => new \DateTimeImmutable(),
                'revision' => new Fragment('revision + 1'),
            ]);
        } catch (ConstrainException) {
            throw SectionDocumentException::of(['meta.slug' => 'taken']);
        }

        $this->invalidatePublication($slug);

        return $expectedRevision + 1;
    }

    /** @return int new revision */
    public function unpublish(int $pageId, int $expectedRevision): int
    {
        $previousSlug = SectionPage::query()->where('id', $pageId)->fetchOne()?->slug;

        $this->cas($pageId, $expectedRevision, [
            'published' => null,
            'slug' => null,
            'published_at' => null,
            'revision' => new Fragment('revision + 1'),
        ]);

        $this->invalidatePublication($previousSlug);

        return $expectedRevision + 1;
    }

    private function invalidatePublication(?string $slug): void
    {
        $this->slugMap->invalidate();
        if ($slug === 'home') {
            // Publishing can move the root route between legacy pages and Sections.
            try {
                cache()->deleteImmediately('flute.pages.all');
            } catch (\Throwable $e) {
                logs()->warning($e);
            }
        }

        PageCacheStore::flush();
    }

    /** @return int new revision */
    public function discardDraft(int $pageId, int $expectedRevision): int
    {
        $page = SectionPage::query()->where('id', $pageId)->fetchOne();
        if ($page === null) {
            throw new StaleRevisionException();
        }

        if ($page->published !== null) {
            // server column-to-column copy, like publish but reverse direction
            $this->cas($pageId, $expectedRevision, [
                'draft' => new Fragment('published'),
                'revision' => new Fragment('revision + 1'),
            ]);
        } else {
            $this->cas($pageId, $expectedRevision, [
                'draft' => $this->encode([
                    'version' => 1,
                    'meta' => ['title' => $page->name, 'slug' => null, 'seo' => ['description' => '']],
                    'sections' => [],
                ]),
                'revision' => new Fragment('revision + 1'),
            ]);
        }

        return $expectedRevision + 1;
    }

    public function delete(int $pageId, int $expectedRevision): void
    {
        $slug = SectionPage::query()->where('id', $pageId)->fetchOne()?->slug;
        $affected = db()->delete('section_pages', ['id' => $pageId, 'revision' => $expectedRevision])->run();
        if ($affected === 0) {
            throw new StaleRevisionException();
        }
        PublishedDocuments::forgetPage($pageId);
        $this->invalidatePublication($slug);
    }

    /**
     * Dirty = draft differs from published. Compare NORMALIZED snapshots,
     * not raw JSON: publish copies column-to-column, but legacy/hand-edited rows may
     * differ in key order/formatting while being semantically equal. No published line
     * (never published / unpublish) → not dirty: the Draft status already means that.
     * If the document no longer normalizes (schema moved after publish) → show dirty:
     * "clean" is unprovable.
     */
    public function isDirty(SectionPage|SectionZone $target): bool
    {
        if ($target->published === null) {
            return false;
        }
        [$draft, $published] = $this->compared($target);

        return $draft !== $published;
    }

    /**
     * The draft and the live version in the shape they are compared in; as stored when one no longer normalizes.
     *
     * @return array{0: array, 1: array}
     */
    public function compared(SectionPage|SectionZone $target): array
    {
        $draft = $target->draft;
        $published = $target->published ?? [];
        if ($draft === $published) {
            return [$draft, $published];
        }

        try {
            return (
                $target instanceof SectionZone
                    ? [$this->normalizer->normalizeZone($draft), $this->normalizer->normalizeZone($published)]
                    : [$this->normalizer->normalize($draft), $this->normalizer->normalize($published)]
            );
        } catch (SectionDocumentException) {
            return [$draft, $published];
        }
    }

    // Zones: same snapshot/CAS flow as pages, keyed via ZoneRegistry; no meta/slug invalidation.

    private const ZONE_EMPTY_DOC = ['version' => 1, 'sections' => []];

    /** The zone's row, or — until the first write — an unsaved one holding its seed (a read never writes). */
    public function zoneOrSeed(string $key): SectionZone
    {
        return $this->fetchZone($key) ?? self::seeded($key);
    }

    /** Zone row is created lazily and idempotently (unique key race → refetch). */
    public function ensureZone(string $key): SectionZone
    {
        $zone = $this->fetchZone($key);
        if ($zone !== null) {
            return $zone;
        }

        $zone = self::seeded($key);
        try {
            $zone->saveOrFail();
        } catch (\Throwable) {
            // create race: another request inserted first — read its row
            $existing = $this->fetchZone($key);
            if ($existing !== null) {
                return $existing;
            }

            throw new StaleRevisionException();
        }

        return $zone;
    }

    private static function seeded(string $key): SectionZone
    {
        $seed = ModuleDocuments::seedOf($key) ?? ZoneSeeds::of($key);

        $zone = new SectionZone();
        $zone->key = $key;
        $zone->draft = $seed ?? self::ZONE_EMPTY_DOC;
        if ($seed !== null) {
            $zone->published = $seed;
            $zone->publishedAt = new \DateTimeImmutable();
        }

        return $zone;
    }

    /** @return int new revision */
    public function saveZoneDraft(string $key, array $doc, int $expectedRevision): int
    {
        $clean = $this->normalizer->normalizeZone($doc);
        $this->guardHtml('section_zones', ['key' => $key, 'revision' => $expectedRevision], $clean);

        return $this->writeZoneDraft($key, $clean, $expectedRevision);
    }

    /**
     * The zone counterpart of revertDraft(): back to a document this zone itself held before.
     *
     * @return int new revision
     */
    public function revertZoneDraft(string $key, array $doc, int $expectedRevision): int
    {
        return $this->writeZoneDraft($key, $this->normalizer->normalizeZone($doc), $expectedRevision);
    }

    private function writeZoneDraft(string $key, array $clean, int $expectedRevision): int
    {
        $this->zoneCas($key, $expectedRevision, [
            'draft' => $this->encode($clean),
            'revision' => self::revBump(),
        ]);

        return $expectedRevision + 1;
    }

    /** @return int new revision */
    public function publishZone(string $key, int $expectedRevision): int
    {
        $zone = $this->fetchZone($key);
        if ($zone === null) {
            throw new StaleRevisionException(); // same as page publish
        }

        // belt: publish what is actually in draft, and it must validate
        self::guardPublish($zone->published, $this->normalizer->normalizeZone($zone->draft));

        // SET published = draft — server column-to-column copy under CAS
        $this->zoneCas($key, $expectedRevision, [
            'published' => self::copyOf('draft'),
            'published_at' => new \DateTimeImmutable(),
            'revision' => self::revBump(),
        ]);

        return $expectedRevision + 1;
    }

    /** @return int new revision */
    public function unpublishZone(string $key, int $expectedRevision): int
    {
        $this->zoneCas($key, $expectedRevision, [
            'published' => null,
            'published_at' => null,
            'revision' => self::revBump(),
        ]);

        return $expectedRevision + 1;
    }

    /** @return int new revision */
    public function discardZoneDraft(string $key, int $expectedRevision): int
    {
        $zone = $this->fetchZone($key);
        if ($zone === null) {
            throw new StaleRevisionException();
        }

        if ($zone->published !== null) {
            // server column-to-column copy, like publish but reverse direction
            $this->zoneCas($key, $expectedRevision, [
                'draft' => self::copyOf('published'),
                'revision' => self::revBump(),
            ]);
        } else {
            $this->zoneCas($key, $expectedRevision, [
                'draft' => $this->encode(self::ZONE_EMPTY_DOC),
                'revision' => self::revBump(),
            ]);
        }

        return $expectedRevision + 1;
    }

    private function fetchZone(string $key): ?SectionZone
    {
        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        $zone = SectionZone::query()->where('key', $key)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed

        return $zone instanceof SectionZone ? $zone : null;
    }

    /** revision is bumped ONLY by the CAS statement (optimistic lock of whole row). */
    private static function revBump(): Fragment
    {
        return new Fragment('revision + 1');
    }

    /**
     * Server column-to-column copy under CAS (publish/discard).
     *
     * @param non-empty-string $column
     */
    private static function copyOf(string $column): Fragment
    {
        return new Fragment($column);
    }

    private function zoneCas(string $key, int $expectedRevision, array $values): void
    {
        $this->casWhere('section_zones', ['key' => $key, 'revision' => $expectedRevision], $values);
        PublishedDocuments::forgetZones();
        if (array_key_exists('published', $values)) {
            PageCacheStore::flush();
        }
    }

    private function cas(int $pageId, int $expectedRevision, array $values): void
    {
        $this->casWhere('section_pages', ['id' => $pageId, 'revision' => $expectedRevision], $values);
        PublishedDocuments::forgetPage($pageId);
    }

    private function casWhere(string $table, array $where, array $values): void
    {
        $affected = db()->update($table, $values, $where)->run();

        if ($affected === 0) {
            throw new StaleRevisionException();
        }

        LoadedRecords::evict(SectionPage::class, SectionZone::class);
    }

    private function assertSlugUsable(string $slug, int $pageId): void
    {
        if ($this->reserved->isListed($slug)) {
            throw SectionDocumentException::of(['meta.slug' => 'reserved']);
        }

        // Router reserve: actual top-level GET route. Exception: the migrating page's own legacy route (disabled at cutover).
        if ($this->reserved->isReserved($slug) && !$this->isOwnLegacyRoute($slug, $pageId)) {
            throw SectionDocumentException::of(['meta.slug' => 'reserved']);
        }

        $existing = SectionPage::query()->where('slug', $slug)->fetchOne();
        if ($existing !== null && $existing->id !== $pageId) {
            throw SectionDocumentException::of(['meta.slug' => 'taken']);
        }
    }

    /** Slug is the migrating page's own legacy route. */
    private function isOwnLegacyRoute(string $slug, int $pageId): bool
    {
        // @mago-expect analysis:missing-magic-method — Cycle ActiveRecord::query()
        $page = SectionPage::query()->where('id', $pageId)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed
        if (!$page instanceof SectionPage || $page->legacyPageId === null) {
            return false;
        }

        // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed
        $legacy = \Flute\Core\Database\Entities\Page::query()->where('id', $page->legacyPageId)->fetchOne();

        return $legacy instanceof \Flute\Core\Database\Entities\Page && $legacy->route === '/' . $slug;
    }

    /**
     * HTML block code may change only for its right holder, whoever calls: compared with the
     * stored draft at the expected revision (a missing row is the stale write the CAS refuses).
     *
     * @param array<string, int|string> $where
     * @throws SectionDocumentException|StaleRevisionException
     */
    private function guardHtml(string $table, array $where, array $clean): void
    {
        $stored = db()->select('draft')->from($table)->where($where)->run()->fetchColumn();
        if (!is_string($stored)) {
            throw new StaleRevisionException();
        }

        $before = json_decode($stored, true);

        HtmlSection::guard(
            is_array($before['sections'] ?? null) ? $before['sections'] : [],
            is_array($clean['sections'] ?? null) ? $clean['sections'] : [],
            HtmlSection::mayWrite(),
        );
    }

    /** Going live is a write of the visitor's page: HTML code new to it takes the same right. */
    private static function guardPublish(?array $live, array $draft): void
    {
        HtmlSection::guard(
            is_array($live['sections'] ?? null) ? $live['sections'] : [],
            is_array($draft['sections'] ?? null) ? $draft['sections'] : [],
            HtmlSection::mayWrite(),
        );
    }

    private function encode(array $doc): string
    {
        // same flags as JsonTypecast::uncast — one format in the column
        return (string) json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
