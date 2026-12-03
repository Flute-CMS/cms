<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

/**
 * A read-only link to a Studio draft or pinned version, for someone without an admin login.
 * Only the SHA-256 of the token is stored; the token is shown once, when the link is made.
 */
#[Entity(table: 'site_share_links')]
#[Table(indexes: [new Index(columns: ['token_hash'], unique: true)])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class SiteShareLink extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 64)]
    public string $tokenHash;

    /** null = the live draft at the time of viewing. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $versionId = null;

    /** Where the link opens. */
    #[Column(type: 'string', size: 255, default: '/')]
    public string $path = '/';

    #[Column(type: 'integer', nullable: true)]
    public ?int $createdBy = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $revokedAt = null;
}
