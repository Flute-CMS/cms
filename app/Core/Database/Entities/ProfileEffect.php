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
 * Animated profile-card overlay a user can equip; the equipped effect is cached by ProfileEffectService.
 */
#[Entity(table: 'profile_effects')]
#[Table(indexes: [new Index(columns: ['active'])])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class ProfileEffect extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    /** Public image path/URL of the effect (animated APNG/GIF overlaying the profile card). */
    #[Column(type: 'string(500)')]
    public string $image;

    /**
     * Layer timeline (null = one looping $image); `image` stays the primary layer for thumbnails.
     *
     * @var list<array<string, int|bool|string>>|null
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $layers = null;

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
