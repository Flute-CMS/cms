<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Statistics of cookie-category choices, not proof of consent: rows are only added and never tied to an account.
 * `visitor_hash` is the hash of the random id kept in the consent cookie.
 */
#[Entity(table: 'cookie_consents')]
#[Table(indexes: [
    new Index(columns: ['visitor_hash']),
    new Index(columns: ['accepted_at']),
])]
class CookieConsentRecord extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', name: 'visitor_hash', size: 64)]
    public string $visitorHash;

    #[Column(type: 'json', typecast: 'json')]
    public array $categories = [];

    #[Column(type: 'string', size: 64)]
    public string $version;

    #[Column(type: 'datetime', name: 'accepted_at')]
    public DateTimeImmutable $acceptedAt;
}
