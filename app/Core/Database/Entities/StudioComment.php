<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * A comment thread on a Studio canvas block: kept apart from drafts, never published or part of a version.
 */
#[Entity(table: 'studio_comments')]
#[Table(indexes: [
    new Index(columns: ['page', 'resolved']),
    new Index(columns: ['thread_id']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class StudioComment extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    /** Path of the page the thread is on (`/`, `/rules`). */
    #[Column(type: 'string(191)')]
    public string $page = '';

    /** The page name when the thread was opened, for the list across pages. */
    #[Column(type: 'string(191)', name: 'page_title', default: '')]
    public string $pageTitle = '';

    /** Block the pin sits on (`data-fs-id`); empty on replies. */
    #[Column(type: 'string(64)', default: '')]
    public string $block = '';

    /** Pin spot inside the block, per mille of its width / height: the pin follows the block. */
    #[Column(type: 'integer', name: 'pin_x', default: 0)]
    public int $pinX = 0;

    #[Column(type: 'integer', name: 'pin_y', default: 0)]
    public int $pinY = 0;

    /** The thread's root comment; null on the root itself. */
    #[Column(type: 'integer', name: 'thread_id', nullable: true)]
    public ?int $threadId = null;

    #[BelongsTo(target: User::class, nullable: true, innerKey: 'author_id', fkOnDelete: 'SET NULL')]
    public ?User $author = null;

    #[Column(type: 'text')]
    public string $body = '';

    /** @var list<int>|null ids of the admins mentioned (and notified) */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $mentions = null;

    #[Column(type: 'boolean', default: false)]
    public bool $resolved = false;

    #[Column(type: 'datetime', name: 'resolved_at', nullable: true)]
    public ?DateTimeImmutable $resolvedAt = null;

    #[Column(type: 'integer', name: 'resolved_by', nullable: true)]
    public ?int $resolvedBy = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;
}
