<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use DateTimeImmutable;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Throwable;

/** Records the invoice state writes instead of running them. */
final class RecordingStates extends InvoiceStates
{
    /** @var list<array{0: string, 1: int, 2: ?string}> */
    public array $calls = [];

    public ?Throwable $throw = null;

    public function pending(int $invoiceId, ?string $externalId = null): void
    {
        $this->record('pending', $invoiceId, $externalId);
    }

    public function failed(int $invoiceId): void
    {
        $this->record('failed', $invoiceId, null);
    }

    public function externalId(int $invoiceId, string $externalId): void
    {
        $this->record('externalId', $invoiceId, $externalId);
    }

    public function expire(?DateTimeImmutable $now = null): int
    {
        return 0;
    }

    private function record(string $what, int $invoiceId, ?string $externalId): void
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        $this->calls[] = [$what, $invoiceId, $externalId];
    }
}
