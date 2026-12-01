<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A signed-in user's report on a reportable object. Owner and text are copied at filing time, as the object may be gone by review.
 */
#[Entity(table: 'content_reports')]
#[Table(indexes: [
    new Index(columns: ['reporter_id', 'subject_type', 'subject_id'], unique: true),
    new Index(columns: ['status', 'created_at']),
    new Index(columns: ['subject_type', 'subject_id', 'status']),
    new Index(columns: ['subject_owner_id']),
])]
class ContentReport extends ActiveRecord
{
    public const OPEN = 'open';
    public const RESOLVED = 'resolved';
    public const REJECTED = 'rejected';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer', name: 'reporter_id')]
    public int $reporterId;

    #[Column(type: 'string', name: 'subject_type', size: 48)]
    public string $subjectType;

    #[Column(type: 'string', name: 'subject_id', size: 64)]
    public string $subjectId;

    #[Column(type: 'integer', name: 'subject_owner_id', nullable: true)]
    public ?int $subjectOwnerId = null;

    #[Column(type: 'string', name: 'subject_title', size: 255, nullable: true)]
    public ?string $subjectTitle = null;

    #[Column(type: 'string', name: 'subject_preview', size: 500, nullable: true)]
    public ?string $subjectPreview = null;

    #[Column(type: 'string', name: 'reason_code', size: 24)]
    public string $reasonCode;

    #[Column(type: 'text', nullable: true)]
    public ?string $comment = null;

    #[Column(type: 'string', size: 16, default: self::OPEN)]
    public string $status = self::OPEN;

    #[Column(type: 'integer', name: 'resolved_by', nullable: true)]
    public ?int $resolvedBy = null;

    #[Column(type: 'datetime', name: 'resolved_at', nullable: true)]
    public ?DateTimeImmutable $resolvedAt = null;

    #[Column(type: 'string', size: 255, nullable: true)]
    public ?string $resolution = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
