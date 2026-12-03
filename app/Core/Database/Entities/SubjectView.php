<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

#[Entity(table: 'subject_views')]
#[Table(indexes: [new Index(columns: ['subject_type', 'subject_id'], unique: true)])]
class SubjectView extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', name: 'subject_type', size: 48)]
    public string $subjectType;

    #[Column(type: 'string', name: 'subject_id', size: 64)]
    public string $subjectId;

    #[Column(type: 'bigInteger', default: 0)]
    public int $views = 0;
}
