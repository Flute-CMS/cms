<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use Flute\Core\Services\EncryptService;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['name'], unique: true),
    new Index(columns: ['adapter'], unique: true),
    new Index(columns: ['enabled']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PaymentGateway extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', unique: true)]
    public string $name;

    #[Column(type: 'string', nullable: true)]
    public ?string $image = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $description = null;

    #[Column(type: 'decimal(5,2)', default: 0)]
    public float $fee = 0;

    #[Column(type: 'decimal(5,2)', default: 0)]
    public float $bonus = 0;

    #[Column(type: 'decimal(10,2)', nullable: true)]
    public ?float $minimumAmount = null;

    #[Column(type: 'string', unique: true)]
    public string $adapter;

    #[Column(type: 'boolean', default: false)]
    public bool $enabled;

    #[Column(type: 'text')]
    public string $additional = '[]';

    /** Ids of the driver's payment methods the owner turned on, in their order; null or [] — one button. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $methods = null;

    /** Place in the top-up window when the owner orders the methods by hand; 0 — as added. */
    #[Column(type: 'integer', default: 0)]
    public int $position = 0;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    public function getSettings(): array
    {
        $decoded = json_decode($this->additional, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $json = EncryptService::decryptStored($this->additional, 'payment gateway settings');
            $decoded = $json === null ? null : json_decode($json, true);
        }

        return is_array($decoded) ? $decoded : [];
    }

    public function setSettings(array $settings): void
    {
        $json = json_encode($settings, JSON_THROW_ON_ERROR);

        // Settings hold PSP secrets: encrypted at write time, and never stored readable when that fails.
        $this->additional = encrypt()->encryptString($json);
    }
}
