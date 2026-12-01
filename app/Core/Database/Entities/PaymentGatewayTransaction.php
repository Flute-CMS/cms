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
 * A gateway's own transaction as it asked the site about it, kept for gateways that must have them repeated back.
 * Not money: the invoice and the ledger stay the truth.
 */
#[Entity(table: 'payment_gateway_transactions')]
#[Table(indexes: [
    new Index(columns: ['gateway', 'external_id'], unique: true),
    new Index(columns: ['gateway', 'transaction_id']),
    new Index(columns: ['gateway', 'created_at']),
])]
class PaymentGatewayTransaction extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(32)')]
    public string $gateway;

    #[Column(type: 'string(128)')]
    public string $externalId;

    #[Column(type: 'string(64)')]
    public string $transactionId;

    /** The driver's own state label. */
    #[Column(type: 'string(32)')]
    public string $state;

    /** The driver's own fields (JSON object). */
    #[Column(type: 'text')]
    public string $data;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $updatedAt;
}
