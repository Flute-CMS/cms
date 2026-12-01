<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * The private chat the site bot writes to for one user, stored when they pressed Start on a one-time deep link.
 */
#[Entity(table: 'telegram_chats')]
#[Table(indexes: [
    new Index(columns: ['user_id'], unique: true),
    new Index(columns: ['chat_id'], unique: true),
])]
class TelegramChat extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'string', size: 32)]
    public string $chat_id;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $username = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
