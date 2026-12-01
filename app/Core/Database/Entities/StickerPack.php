<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A pack of the site's stickers: reactions and pictures in comments.
 */
#[Entity(table: 'sticker_packs')]
#[Table(indexes: [
    new Index(columns: ['position']),
    new Index(columns: ['source'], unique: true),
])]
class StickerPack extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 64)]
    public string $title = '';

    #[Column(type: 'integer', default: 0)]
    public int $position = 0;

    #[Column(type: 'boolean', default: true)]
    public bool $enabled = true;

    /** @var list<int>|null roles whose holders may use the pack; null or empty = every signed-in user */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $roles = null;

    /** Where the pack was imported from (`telegram:<set name>`); a second import updates the same pack. */
    #[Column(type: 'string', size: 96, nullable: true)]
    public ?string $source = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
