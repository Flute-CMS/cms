<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;

final class InvoiceRef
{
    /** @param Money $amount amount to pay in the invoice currency */
    public function __construct(
        public readonly string $transactionId,
        public readonly ?string $externalId,
        public readonly Money $amount,
        public readonly bool $paid,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
