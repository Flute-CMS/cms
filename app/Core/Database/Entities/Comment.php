<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A comment under any commentable object. Deleting only marks it: a deleted comment with replies stays as a placeholder.
 */
#[Entity(table: 'comments')]
#[Table(indexes: [
    new Index(columns: ['subject_type', 'subject_id', 'status', 'id']),
    new Index(columns: ['parent_id']),
    new Index(columns: ['user_id', 'id']),
    new Index(columns: ['status', 'created_at']),
])]
// Counts read earlier in the request are read again after a change (Discussion\Comments).
#[\Cycle\ORM\Entity\Behavior\Hook(callable: [\Flute\Core\Discussion\Comments::class, 'changed'], events: [
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnDelete::class,
])]
class Comment extends ActiveRecord
{
    public const PENDING = 'pending';
    public const PUBLISHED = 'published';
    public const HIDDEN = 'hidden';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', name: 'subject_type', size: 48)]
    public string $subjectType;

    #[Column(type: 'string', name: 'subject_id', size: 64)]
    public string $subjectId;

    #[Column(type: 'integer', name: 'parent_id', nullable: true)]
    public ?int $parentId = null;

    /** The reply this one answers, when that is not the branch's top comment. */
    #[Column(type: 'integer', name: 'reply_to_id', nullable: true)]
    public ?int $replyToId = null;

    #[Column(type: 'integer', name: 'user_id', nullable: true)]
    public ?int $userId = null;

    #[Column(type: 'text')]
    public string $body = '';

    #[Column(type: 'string', size: 16, default: self::PUBLISHED)]
    public string $status = self::PUBLISHED;

    #[Column(type: 'datetime', name: 'pinned_at', nullable: true)]
    public ?DateTimeImmutable $pinnedAt = null;

    #[Column(type: 'datetime', name: 'edited_at', nullable: true)]
    public ?DateTimeImmutable $editedAt = null;

    #[Column(type: 'datetime', name: 'deleted_at', nullable: true)]
    public ?DateTimeImmutable $deletedAt = null;

    /** First time the comment became public; an edit sent back to moderation keeps it. */
    #[Column(type: 'datetime', name: 'published_at', nullable: true)]
    public ?DateTimeImmutable $publishedAt = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    /** @return bool whether this is its first publication */
    public function markPublished(): bool
    {
        $this->status = self::PUBLISHED;
        if ($this->publishedAt !== null) {
            return false;
        }
        $this->publishedAt = new DateTimeImmutable();

        return true;
    }

    public function isPublic(): bool
    {
        return $this->status === self::PUBLISHED && $this->deletedAt === null;
    }
}
