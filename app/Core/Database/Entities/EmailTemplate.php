<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * Admin override of one e-mail in one locale; a missing row means the code default applies.
 */
#[Entity(table: 'email_templates')]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
#[Index(columns: ['template_key', 'locale'], unique: true)]
class EmailTemplate extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(191)', name: 'template_key')]
    public string $templateKey;

    #[Column(type: 'string(16)')]
    public string $locale;

    #[Column(type: 'string')]
    public string $subject;

    #[Column(type: 'string', nullable: true)]
    public ?string $preheader = null;

    #[Column(type: 'longText')]
    public string $body;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;
}
