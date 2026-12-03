<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A prepaid code a gateway was asked about: the unique (gateway, code hash) pair makes one code one credit on every host.
 */
#[Entity(table: 'payment_redeemed_codes')]
#[Table(indexes: [
    new Index(columns: ['gateway', 'code_hash'], unique: true),
])]
class PaymentRedeemedCode extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(32)')]
    public string $gateway;

    /** sha256 of the code in upper case without spaces; the code itself is never stored. */
    #[Column(type: 'string(64)')]
    public string $codeHash;

    /** The invoice opened for the code; null while the gateway is being asked. */
    #[Column(type: 'string(64)', nullable: true)]
    public ?string $transactionId = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;
}
