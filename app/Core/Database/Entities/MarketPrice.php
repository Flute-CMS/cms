<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/** Keyed by the full market name, wear and StatTrak included. */
#[Entity(table: 'market_prices')]
#[Table(indexes: [
    new Index(columns: ['app_id', 'source', 'currency', 'name'], unique: true),
    new Index(columns: ['updated_at']),
])]
class MarketPrice extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $app_id;

    #[Column(type: 'string', size: 16)]
    public string $source;

    #[Column(type: 'string', size: 3)]
    public string $currency;

    #[Column(type: 'string', size: 190)]
    public string $name;

    /** Minor units; null = the market knows the name but nobody sells it. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $price = null;

    #[Column(type: 'integer', default: 0)]
    public int $volume = 0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $updated_at;
}
