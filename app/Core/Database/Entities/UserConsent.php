<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Journal of accepted legal documents; rows are only ever added. version is the hash of the text the user saw.
 */
#[Entity(table: 'user_consents')]
#[Table(indexes: [
    new Index(columns: ['user_id', 'document', 'accepted_at']),
])]
class UserConsent extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'string', size: 16)]
    public string $document;

    #[Column(type: 'string', size: 64)]
    public string $version;

    #[Column(type: 'string', size: 8)]
    public string $locale;

    #[Column(type: 'string', size: 16)]
    public string $source;

    #[Column(type: 'string', name: 'ip_hash', size: 64, nullable: true)]
    public ?string $ipHash = null;

    #[Column(type: 'datetime', name: 'accepted_at')]
    public DateTimeImmutable $acceptedAt;
}
