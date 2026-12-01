<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;
use Flute\Core\Services\EncryptService;

#[Entity(table: 'platform_installation')]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PlatformInstallation extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(64)')]
    public string $installUuid;

    #[Column(type: 'string(64)', nullable: true)]
    public ?string $installationId = null;

    #[Column(type: 'string(64)', nullable: true)]
    public ?string $licenseId = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $installationToken = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $licenseKey = null;

    #[Column(type: 'string(255)', nullable: true)]
    public ?string $canonicalDomain = null;

    #[Column(type: 'string(32)', default: 'inactive')]
    public string $status = 'inactive';

    /** @var array<string,mixed> */
    #[Column(type: 'json', typecast: 'json')]
    public array $entitlements = [];

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $serverTime = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $nextSyncAfter = null;

    /** @var ?array<string,string> kid => base64 Ed25519 public key learned at connect */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $platformKeys = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $lastSyncAt = null;

    #[Column(type: 'string(255)', nullable: true)]
    public ?string $lastError = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $updatedAt;

    public function installationTokenPlain(): string
    {
        if ($this->installationToken === null || $this->installationToken === '') {
            return '';
        }

        return EncryptService::decryptStored($this->installationToken, 'platform installation token') ?? '';
    }

    public function licenseKeyPlain(): string
    {
        if ($this->licenseKey === null || $this->licenseKey === '') {
            return '';
        }

        return EncryptService::decryptStored($this->licenseKey, 'platform license key') ?? '';
    }
}
