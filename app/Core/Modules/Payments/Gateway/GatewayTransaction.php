<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;

final class GatewayTransaction
{
    /** @param array<string, mixed> $data the driver's own fields */
    public function __construct(
        public readonly string $externalId,
        public readonly string $transactionId,
        public readonly string $state,
        public readonly array $data,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
