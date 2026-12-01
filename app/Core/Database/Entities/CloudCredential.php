<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;
use Flute\Core\Services\EncryptService;

#[Entity(table: 'platform_cloud_credential')]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class CloudCredential extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(64)')]
    public string $keyId;

    #[Column(type: 'text')]
    public string $fullKey;

    #[Column(type: 'text')]
    public string $hmacSecret;

    #[Column(type: 'boolean', default: false)]
    public bool $retiring = false;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $retiringUntil = null;

    #[Column(type: 'boolean', default: true)]
    public bool $active = true;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function fullKeyPlain(): string
    {
        return EncryptService::decryptStored($this->fullKey, 'cloud key') ?? '';
    }

    public function hmacSecretPlain(): string
    {
        return EncryptService::decryptStored($this->hmacSecret, 'cloud HMAC secret') ?? '';
    }
}
