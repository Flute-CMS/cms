<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * A decorative avatar frame a user can equip; the equipped frame is resolved and cached by AvatarFrameService.
 */
#[Entity(table: 'avatar_frames')]
#[Table(indexes: [new Index(columns: ['active']), new Index(columns: ['kind'])])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class AvatarFrame extends ActiveRecord
{
    public const KIND_AVATAR = 'avatar';

    /** Profile frame: wraps the whole profile card, rendered as a 9-slice border image. */
    public const KIND_PROFILE = 'profile';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'enum(avatar,profile)', default: 'avatar')]
    public string $kind = self::KIND_AVATAR;

    #[Column(type: 'string')]
    public string $name;

    /** Public image path/URL of the frame PNG (transparent centre, decoration around). */
    #[Column(type: 'string(500)')]
    public string $image;

    #[Column(type: 'boolean', default: true)]
    public bool $active = true;

    /** Price in balance units; 0 = free for everyone. */
    #[Column(type: 'decimal(10,2)', default: 0)]
    public float $price = 0.0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function imageUrl(): string
    {
        return $this->image === '' ? '' : (string) asset($this->image);
    }
}
