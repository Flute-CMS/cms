<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Payment;

use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Support\InvoiceStatus;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceStatusTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string}> */
    public static function unpaid(): iterable
    {
        yield 'waiting' => [InvoiceStates::PENDING, '+1 hour', 'unpaid'];
        yield 'no deadline' => [InvoiceStates::CREATED, null, 'unpaid'];
        yield 'not yet swept' => [InvoiceStates::PENDING, '-1 hour', 'expired'];
        yield 'expired' => [InvoiceStates::EXPIRED, null, 'expired'];
        yield 'declined wins over the deadline' => [InvoiceStates::FAILED, '-1 hour', 'rejected'];
        yield 'in review wins over the deadline' => [InvoiceStates::REVIEW, '-1 hour', 'review'];
        yield 'being decided' => [InvoiceStates::DECIDING, null, 'review'];
    }

    #[DataProvider('unpaid')]
    public function test_an_unpaid_invoice_says_why(string $state, ?string $expires, string $shown): void
    {
        $invoice = new PaymentInvoice();
        $invoice->isPaid = false;
        $invoice->status = $state;
        $invoice->expiresAt = $expires !== null ? new DateTimeImmutable($expires) : null;

        self::assertSame($shown, InvoiceStatus::of($invoice, []));
    }
}
