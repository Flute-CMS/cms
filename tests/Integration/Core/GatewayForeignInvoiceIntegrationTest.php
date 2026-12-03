<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A verified event moves only the money of its own gateway's invoices, in the invoice's own currency.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayForeignInvoiceIntegrationTest extends IntegrationTestCase
{
    private GatewaySandbox $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for(
            $this->bootApp('/api/payments/FakeNative/webhook', 'POST'),
            FakeNativeGateway::class,
            ['secret' => 'phpunit-foreign-secret'],
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->cleanup();
        }

        parent::tearDown();
    }

    public function test_refund_or_lost_dispute_reported_by_another_gateway_takes_nothing_back(): void
    {
        $invoice = $this->paidInvoiceOf('ExampleOtherGateway');
        $tx = (string) $invoice->transactionId;
        $rub = GatewayCheckout::FALLBACK_CURRENCY;

        $refund = $this->sandbox->apply(GatewayEvent::refund($tx, Money::ofMajor('40.00', $rub), 'refund-1'));
        $dispute = $this->sandbox->apply(GatewayEvent::disputeLost($tx, 'dispute-1'));

        self::assertSame([OutcomeStatus::Rejected, OutcomeStatus::Rejected], [$refund->status, $dispute->status]);
        self::assertSame(100.0, $this->sandbox->balance($invoice));
        self::assertSame(1, $this->sandbox->ledgerRows($invoice), 'only the top-up');
        self::assertSame(0, $this->rows('payment_reversals', $invoice));
        self::assertSame(0, $this->rows('payment_chargebacks', $invoice));
    }

    public function test_refund_reported_by_the_invoice_gateway_is_taken_back(): void
    {
        $invoice = $this->paidInvoiceOf(null);

        $outcome = $this->sandbox->apply(GatewayEvent::refund(
            (string) $invoice->transactionId,
            Money::ofMajor('40.00', GatewayCheckout::FALLBACK_CURRENCY),
            'refund-1',
        ));

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        self::assertSame(60.0, $this->sandbox->balance($invoice));
    }

    public function test_payment_in_another_currency_than_the_invoice_is_refused(): void
    {
        $invoice = $this->sandbox->invoice('100.00');

        $outcome = $this->sandbox->apply(GatewayEvent::paid(
            (string) $invoice->transactionId,
            Money::ofMajor('100.00', 'USD'),
            'paid-usd',
        ));

        self::assertSame([OutcomeStatus::Rejected, 'currency_mismatch'], [$outcome->status, $outcome->reason]);
        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertSame(0.0, $this->sandbox->balance($invoice));
    }

    private function paidInvoiceOf(?string $gateway): PaymentInvoice
    {
        $invoice = $this->sandbox->invoice('100.00', $gateway);
        payments()->processor()->setInvoiceAsPaidManually((string) $invoice->transactionId);
        self::assertSame(100.0, $this->sandbox->balance($invoice));

        return $invoice;
    }

    private function rows(string $table, PaymentInvoice $invoice): int
    {
        return db()->select()->from($table)->where('invoice_id', $invoice->id)->count();
    }
}
