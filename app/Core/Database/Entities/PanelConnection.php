<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['enabled']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PanelConnection extends ActiveRecord
{
    public const TYPE_PTERODACTYL = 'pterodactyl';

    public const TYPE_PELICAN = 'pelican';

    public const TYPE_MYARENA = 'myarena';

    public const TYPE_CSHOST = 'cshost';

    public const TYPE_GAMEAP = 'gameap';

    public const TYPE_MULTICRAFT = 'multicraft';

    public const TYPE_NITRADO = 'nitrado';

    public const TYPE_PUFFERPANEL = 'pufferpanel';

    public const TYPE_AMP = 'amp';

    public const TYPE_MCSMANAGER = 'mcsmanager';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string', default: self::TYPE_PTERODACTYL)]
    public string $type = self::TYPE_PTERODACTYL;

    #[Column(type: 'string')]
    public string $url;

    #[Column(type: 'text', nullable: true)]
    public ?string $application_key = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $client_key = null;

    #[Column(type: 'boolean', default: true)]
    public bool $enabled = true;

    /** Result of the last connectivity check: 'ok', 'error', or null (never tested). */
    #[Column(type: 'string', nullable: true)]
    public ?string $last_status = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $last_checked_at = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $last_error = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    public function baseUrl(): string
    {
        return rtrim(trim($this->url), '/');
    }

    /** A hosting token addresses one server and the host has no panel page to link to. */
    public function isHostingToken(): bool
    {
        return in_array($this->type, [self::TYPE_MYARENA, self::TYPE_CSHOST], true);
    }

    public function isBroken(): bool
    {
        return $this->last_status === 'error';
    }

    public function recordCheck(bool $ok, ?string $error = null): void
    {
        $this->last_status = $ok ? 'ok' : 'error';
        $this->last_error = $ok ? null : $error;
        $this->last_checked_at = new \DateTimeImmutable();
        $this->save();
    }
}
