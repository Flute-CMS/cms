<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

/**
 * Section page: draft and published atomic snapshots {version, meta:{title, slug, seo}, sections:[…]}
 * plus a CAS revision column.
 */
#[Entity(table: 'section_pages')]
#[Table(indexes: [
    new Index(columns: ['slug'], unique: true),
    new Index(columns: ['legacy_page_id'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
// What visitors see of it is cached: every write through the ORM drops that copy.
#[Behavior\Hook(callable: [\Flute\Core\Modules\Sections\Services\PublishedDocuments::class, 'forgetPage'], events: [
    Behavior\Event\Mapper\Command\OnCreate::class,
    Behavior\Event\Mapper\Command\OnUpdate::class,
    Behavior\Event\Mapper\Command\OnDelete::class,
])]
class SectionPage extends ActiveRecord
{
    /** Native section page — no legacy Page link. */
    public const MIGRATION_NONE = '';

    /** Converted from legacy Page; legacy route still active. */
    public const MIGRATION_CONVERTED = 'converted';

    /** Section route on, legacy route off (cutover). */
    public const MIGRATION_CUTOVER = 'cutover';

    /** Cutover rolled back: legacy route active again; SectionPage kept. */
    public const MIGRATION_ROLLED_BACK = 'rolled_back';

    #[Column(type: 'primary')]
    public int $id;

    /** Studio-only internal name; not published. */
    #[Column(type: 'string', default: '')]
    public string $name = '';

    /** Denormalized published.meta.slug on publish; null until first publish. */
    #[Column(type: 'string', nullable: true)]
    public ?string $slug = null;

    // longText, not text: TEXT (64 KiB) silently truncates large documents.
    #[Column(type: 'longText', nullable: false, typecast: 'json')]
    public array $draft = [];

    #[Column(type: 'longText', nullable: true, typecast: 'json')]
    public ?array $published = null;

    /** Optimistic-lock version of the whole row; bumps only via CAS statements. */
    #[Column(type: 'integer', default: 0)]
    public int $revision = 0;

    /**
     * Legacy `pages` row id this page converted from; a stable idempotency anchor, null on native pages.
     */
    #[Column(type: 'integer', nullable: true)]
    public ?int $legacyPageId = null;

    #[Column(type: 'string', default: '')]
    public string $migrationState = self::MIGRATION_NONE;

    /** Guests-only visibility (legacy Page parity). */
    #[Column(type: 'boolean', default: false)]
    public bool $visibleOnlyForGuests = false;

    /** Logged-in-only visibility (legacy Page parity). */
    #[Column(type: 'boolean', default: false)]
    public bool $visibleOnlyForLoggedIn = false;

    /** Permission names (legacy Page route middleware parity); null/[] = public. */
    #[Column(type: 'longText', nullable: true, typecast: 'json')]
    public ?array $permissions = null;

    #[Column(type: 'datetime', nullable: true, name: 'published_at')]
    public ?\DateTimeImmutable $publishedAt = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /** Same semantics as legacy Page::isAccessibleBy. */
    public function isAccessibleBy(bool $isLoggedIn): bool
    {
        if ($this->visibleOnlyForGuests && $isLoggedIn) {
            return false;
        }
        if ($this->visibleOnlyForLoggedIn && !$isLoggedIn) {
            return false;
        }

        return true;
    }

    /** The page title the editor shows (draft meta title in the viewer's language), falling back to the internal name. */
    public function displayName(): string
    {
        $title = $this->draft['meta']['title'] ?? null;
        $title = is_string($title) ? trim(transValue($title)) : '';

        return $title !== '' ? $title : $this->name;
    }

    /**
     * A published "home" page wins over the legacy home route, which would otherwise boot first and hide it.
     */
    public static function hasPublishedHome(): bool
    {
        return (
            db()
                ->select()
                ->from('section_pages')
                ->where('slug', 'home')
                ->where('published', '!=', null)
                ->where('published_at', '!=', null)
                ->count() > 0
        );
    }

    /**
     * Legacy page ids already cut over; their routes must be skipped by the legacy route manager.
     * @return list<int>
     */
    public static function cutoverLegacyPageIds(): array
    {
        $rows = db()
            ->select('legacy_page_id')
            ->from('section_pages')
            ->where('migration_state', self::MIGRATION_CUTOVER)
            ->where('legacy_page_id', '!=', null)
            ->fetchAll();

        return array_values(array_map(static fn(array $row): int => (int) $row['legacy_page_id'], $rows));
    }
}
