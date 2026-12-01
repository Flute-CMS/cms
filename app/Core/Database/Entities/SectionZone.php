<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

/**
 * Named section zone on a non-section page (e.g. servers.above); the key always comes from ZoneRegistry.
 * Same snapshot shape as SectionPage, without meta.
 */
#[Entity(table: 'section_zones')]
#[Table(indexes: [
    new Index(columns: ['key'], unique: true),
])]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
// What visitors see of it is cached: every write through the ORM drops that copy.
#[Behavior\Hook(callable: [\Flute\Core\Modules\Sections\Services\PublishedDocuments::class, 'forgetZones'], events: [
    Behavior\Event\Mapper\Command\OnCreate::class,
    Behavior\Event\Mapper\Command\OnUpdate::class,
    Behavior\Event\Mapper\Command\OnDelete::class,
])]
class SectionZone extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    /** ZoneRegistry key ('servers.above'); declared in code, not user input. */
    #[Column(type: 'string', default: '')]
    public string $key = '';

    // longText, not text: TEXT (64 KiB) silently truncates large documents.
    #[Column(type: 'longText', nullable: false, typecast: 'json')]
    public array $draft = [];

    #[Column(type: 'longText', nullable: true, typecast: 'json')]
    public ?array $published = null;

    /** Optimistic-lock version of the whole row; bumps only via CAS statements. */
    #[Column(type: 'integer', default: 0)]
    public int $revision = 0;

    #[Column(type: 'datetime', nullable: true, name: 'published_at')]
    public ?\DateTimeImmutable $publishedAt = null;

    #[Column(type: 'datetime', nullable: true, name: 'updated_at')]
    public ?\DateTimeImmutable $updatedAt = null;
}
