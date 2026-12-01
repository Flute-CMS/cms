<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A picture inserted into kit editor text; it shares the upload folder with avatars and covers, so this row tells them apart.
 */
#[Entity(table: 'editor_uploads')]
#[Table(indexes: [new Index(columns: ['path'], unique: true), new Index(columns: ['checked_at'])])]
class EditorUpload extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(191)')]
    public string $path;

    #[Column(type: 'string(64)')]
    public string $scope;

    #[Column(type: 'integer', name: 'user_id')]
    public int $userId;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', name: 'checked_at', nullable: true)]
    public ?DateTimeImmutable $checkedAt = null;
}
