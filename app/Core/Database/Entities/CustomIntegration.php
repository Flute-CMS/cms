<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

/**
 * An admin-defined integration entry shown in the integrations overview even with no connection wired to it.
 */
#[Entity]
#[Table(indexes: [
    new Index(columns: ['integration_key'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class CustomIntegration extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $integration_key;

    #[Column(type: 'string')]
    public string $label;

    #[Column(type: 'string', nullable: true)]
    public ?string $url = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;
}
