<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Services\ReversalLedger;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Integration\Core\Fixtures\OpenAmountNativeGateway;
use Flute\Tests\Support\Payments\GatewayContractTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Open-amount gateway contract on the real credit path: the site's ceiling, invoice rate, rollback and the Steam payer field. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OpenAmountGatewayIntegrationTest extends GatewayContractTestCase
{
    private const SECRET = 'phpunit-open-amount-secret';

    private const STEAM = '76561198000000001';

    protected function driverClass(): string
    {
        return OpenAmountNativeGateway::class;
    }

    protected function settings(): array
    {
        return ['secret' => self::SECRET];
    }

    protected function paidNotification(string $transactionId, string $amount, string $method): FluteRequest
    {
        return $this->signed(['tx' => $transactionId, 'amount' => $amount], $method);
    }

    protected function forgedNotification(string $transactionId, string $amount): FluteRequest
    {
        return $this->sandbox->notification(['tx' => $transactionId, 'amount' => $amount, 'sign' => md5('forged')]);
    }

    public function test_more_than_the_site_maximum_is_refused(): void
    {
        config()->set('lk.max_single_amount', 500);
        $invoice = $this->sandbox->invoice(self::AMOUNT);

        $response = $this->sandbox->deliver($this->paidNotification(
            (string) $invoice->transactionId,
            '500.01',
            'POST',
        ));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertSame(0.0, $this->sandbox->balance($invoice));
    }

    public function test_the_reported_sum_buys_balance_at_the_invoice_rate_and_a_rollback_takes_it_back(): void
    {
        $invoice = $this->sandbox->invoice(self::AMOUNT, currency: 'USD');
        $invoice->exchangeRate = 2.0;
        $invoice->save();
        $tx = (string) $invoice->transactionId;

        $this->sandbox->deliver($this->paidNotification($tx, '30.50', 'POST'));
        self::assertSame(61.0, $this->sandbox->balance($invoice));

        $rollback = $this->sandbox->deliver($this->signed(['tx' => $tx, 'amount' => '30.50', 'rollback' => '1']));

        self::assertLessThan(400, $rollback->getStatusCode());
        self::assertSame(0.0, $this->sandbox->balance($invoice));
    }

    public function test_the_steam_payer_field_is_filled_from_the_account_and_typed_as_a_profile_link(): void
    {
        $invoice = $this->sandbox->invoice(self::AMOUNT);
        $checkout = app(GatewayCheckout::class);

        self::assertSame([], $checkout->prefilled($invoice, OpenAmountNativeGateway::ID));
        self::assertFalse(
            $checkout->mustAsk(OpenAmountNativeGateway::ID, []),
            'an optional field never stops the payment',
        );

        $invoice->recipientSource = 'steam:' . self::STEAM;
        self::assertSame(['steamId' => self::STEAM], $checkout->prefilled($invoice, OpenAmountNativeGateway::ID));

        $typed = $checkout->validatePayer(OpenAmountNativeGateway::ID, [
            'steamId' => 'https://steamcommunity.com/profiles/' . self::STEAM . '/',
        ]);
        $bad = $checkout->validatePayer(OpenAmountNativeGateway::ID, ['steamId' => 'not a steam id']);

        self::assertSame(['steamId' => self::STEAM], $typed['values']);
        self::assertSame(['steamId' => 'lk.pay.field_invalid'], $bad['errors']);
    }

    public function test_the_refund_ceiling_is_the_sum_the_gateway_reported_not_one_rebuilt_from_the_base(): void
    {
        $this->sandbox->gateway->fee = 15.0;
        $this->sandbox->gateway->minimumAmount = 1.0;
        $this->sandbox->gateway->save();

        // 4.18 less 15 % keeps 3.63, and 3.63 + 15 % would be 4.17; 4.10 would be rebuilt as 4.11.
        foreach (['4.18' => 418, '4.10' => 410] as $reported => $ceiling) {
            $invoice = $this->sandbox->invoice(self::AMOUNT);
            $this->sandbox->deliver($this->paidNotification((string) $invoice->transactionId, $reported, 'POST'));
            orm()->getHeap()->clean();

            $paid = PaymentInvoice::findByPK($invoice->id);
            self::assertTrue($paid->isPaid);
            self::assertSame($ceiling, ReversalLedger::paidMinor($paid));
        }
    }

    public function test_a_manual_credit_needs_the_amount_that_arrived(): void
    {
        $invoice = $this->sandbox->invoice(self::AMOUNT);
        $tx = (string) $invoice->transactionId;

        try {
            payments()->processor()->setInvoiceAsPaidManually($tx);
            self::fail('the payer\'s hint must not be credited by hand');
        } catch (PaymentException) {
            $this->addToAssertionCount(1);
        }
        self::assertFalse($this->sandbox->isPaid($invoice));

        payments()->processor()->setInvoiceAsPaidManually($tx, '75,25');

        self::assertSame(75.25, $this->sandbox->balance($invoice));
    }

    public function test_taking_back_what_was_never_credited_is_answered_and_journaled_as_ignored(): void
    {
        $invoice = $this->sandbox->invoice(self::AMOUNT);
        $tx = (string) $invoice->transactionId;

        $response = $this->sandbox->deliver($this->signed(['tx' => $tx, 'amount' => '30.50', 'rollback' => '1']));

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertStringContainsString('not_paid', $this->sandbox->journal());
        self::assertStringNotContainsString('rejected', $this->sandbox->journal());
    }

    /** @param array<string, string> $fields */
    private function signed(array $fields, string $method = 'POST'): FluteRequest
    {
        return $this->sandbox->notification(
            $fields + ['sign' => OpenAmountNativeGateway::sign($fields['tx'], $fields['amount'], self::SECRET)],
            $method,
        );
    }
}
