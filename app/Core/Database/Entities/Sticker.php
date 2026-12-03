<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * One sticker of a pack. `file` is a public path; `still` is its first frame for an animated one.
 */
#[Entity(table: 'stickers')]
#[Table(indexes: [
    new Index(columns: ['pack_id', 'position']),
    new Index(columns: ['pack_id', 'source_id'], unique: true),
])]
class Sticker extends ActiveRecord
{
    public const IMAGE = 'image';
    public const ANIMATED = 'animated';
    public const LOTTIE = 'lottie';
    public const VIDEO = 'video';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer', name: 'pack_id')]
    public int $packId;

    #[Column(type: 'string', size: 16, default: self::IMAGE)]
    public string $kind = self::IMAGE;

    #[Column(type: 'string', size: 255)]
    public string $file = '';

    #[Column(type: 'string', size: 255, nullable: true)]
    public ?string $still = null;

    /** The emoji it stands for: its alt text and what the picker search finds it by. */
    #[Column(type: 'string', size: 32, default: '')]
    public string $emoji = '';

    #[Column(type: 'integer', default: 0)]
    public int $position = 0;

    /** The sticker's id at its source (Telegram's `file_unique_id`), so an import updates it in place. */
    #[Column(type: 'string', name: 'source_id', size: 64, nullable: true)]
    public ?string $sourceId = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
