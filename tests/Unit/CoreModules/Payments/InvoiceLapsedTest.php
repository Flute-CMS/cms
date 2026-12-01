<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Tests\Support\FluteTestCase;

final class InvoiceLapsedTest extends FluteTestCase
{
    private const NOW = '2020-01-01 12:00:00';

    public function test_an_invoice_lapses_at_its_deadline_not_a_second_later(): void
    {
        $now = new DateTimeImmutable(self::NOW);

        self::assertTrue(InvoiceStates::lapsed($this->invoice('pending', $now), $now));
        self::assertTrue(InvoiceStates::lapsed($this->invoice('pending', $now->modify('-1 second')), $now));
        self::assertFalse(InvoiceStates::lapsed($this->invoice('pending', $now->modify('+1 second')), $now));
    }

    public function test_the_given_clock_decides_not_the_wall_clock(): void
    {
        $now = new DateTimeImmutable(self::NOW);

        self::assertFalse(InvoiceStates::lapsed($this->invoice('pending', $now->modify('+1 day')), $now));
    }

    public function test_an_expired_status_lapses_without_a_deadline_and_no_deadline_never_does(): void
    {
        $now = new DateTimeImmutable(self::NOW);

        self::assertTrue(InvoiceStates::lapsed($this->invoice(InvoiceStates::EXPIRED, null), $now));
        self::assertFalse(InvoiceStates::lapsed($this->invoice('pending', null), $now));
    }

    private function invoice(string $status, ?DateTimeImmutable $expiresAt): PaymentInvoice
    {
        $invoice = new PaymentInvoice();
        $invoice->status = $status;
        $invoice->expiresAt = $expiresAt;

        return $invoice;
    }
}
