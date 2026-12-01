<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Kernel\PageCacheStore;

/**
 * What visitors are shown of pages and zones, kept in the cache: a visitor's page then needs no database
 * connection at all (on a shared host the database is often another machine).
 *
 * Dropped by every write: the service's own statements call forget*() and the two entities carry a hook for
 * writes made through the ORM; the TTL is the backstop for a write that reached the table some other way.
 * Drafts are never read from here.
 */
final class PublishedDocuments
{
    public const TTL = 300;

    private const ZONES = 'sections.published.zones';

    private const PAGE = 'sections.published.page.';

    /**
     * @return array<string, array> zone key => published document
     */
    public static function zones(): array
    {
        return cache()->callback(self::ZONES, self::readZones(...), self::TTL);
    }

    /** The page row, detached from the ORM: read it, never save it. Null = no such page. */
    public static function page(int $id): ?SectionPage
    {
        $page = cache()->get(self::PAGE . $id);

        if ($page instanceof SectionPage) {
            return $page;
        }

        $page = SectionPage::query()->where('id', $id)->fetchOne();

        if (!$page instanceof SectionPage) {
            return null;
        }

        if ($page->published !== null) {
            cache()->set(self::PAGE . $id, $page, self::TTL);
        }

        return $page;
    }

    public static function forgetZones(?object $event = null): void
    {
        cache()->delete(self::ZONES);
        if ($event !== null) {
            PageCacheStore::flush();
        }
    }

    /** @param int|object $page a page id, or the ORM event of a written page */
    public static function forgetPage(int|object $page): void
    {
        $id = is_int($page) ? $page : $page->entity->id ?? null;

        if (is_int($id)) {
            cache()->delete(self::PAGE . $id);
            if (is_object($page)) {
                PageCacheStore::flush();
            }
        }
    }

    /**
     * @return array<string, array>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator — Cycle DBAL is vendor
     */
    private static function readZones(): array
    {
        $zones = [];

        foreach (db()->select('key', 'published')->from('section_zones')->fetchAll() as $row) {
            $document = is_string($row['published'] ?? null) ? json_decode($row['published'], true) : null;

            if (is_array($document)) {
                $zones[(string) $row['key']] = $document;
            }
        }

        return $zones;
    }
}
