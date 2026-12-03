<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * Admin-authored display-name style; css is scoped to .nick-style--{slug} only when the shared stylesheet is compiled.
 */
#[Entity(table: 'nickname_styles')]
#[Table(indexes: [new Index(columns: ['slug'], unique: true), new Index(columns: ['active', 'sort'])])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class NicknameStyle extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string(64)')]
    public string $slug;

    #[Column(type: 'text')]
    public string $css = '';

    /** Bundled font slug ({@see \Flute\Core\Modules\Studio\Fonts\FontRegistry}); null = inherit. */
    #[Column(type: 'string(64)', nullable: true)]
    public ?string $font = null;

    #[Column(type: 'boolean', default: true)]
    public bool $active = true;

    #[Column(type: 'integer', default: 0)]
    public int $sort = 0;

    /** Price in balance units; 0 = free for everyone. */
    #[Column(type: 'decimal(10,2)', default: 0)]
    public float $price = 0.0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function cssClass(): string
    {
        return 'nick-style nick-style--' . $this->slug;
    }
}
