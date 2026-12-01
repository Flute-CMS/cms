<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\RecordingProcessor;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\TestableIntake;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

require_once __DIR__ . '/Fixtures/helpers.php';

/**
 * Guards on the notification path: the invalid-attempt limit comes before the driver is asked anything, an invoice created
 * without a currency gets the one the gateway was told, and a failure is announced by one delivery only.
 */
final class GatewayIntakeGuardsTest extends FluteTestCase
{
    private const SECRET = 's3cr3t-key';
    private const ID = 'FakeNative';
    private const TX = 'tx_100';

    private FakeNativeGateway $driver;

    private RecordingProcessor $processor;

    private EventDispatcher $events;

    private TestableIntake $intake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeNativeGateway();
        $this->processor = new RecordingProcessor();
        $this->events = new EventDispatcher();

        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );

        $gateway = new PaymentGateway();
        $gateway->adapter = self::ID;
        $gateway->enabled = true;
        $gateway->additional = (string) json_encode(['secret' => self::SECRET]);
        $this->intake->gateway = $gateway;
    }

    public function test_exhausted_invalid_limit_refuses_before_the_driver_is_asked(): void
    {
        $parsed = 0;
        $this->driver->parser = static function () use (&$parsed): GatewayEvent {
            $parsed++;

            return GatewayEvent::paid(self::TX, '42.00');
        };
        $this->intake->limitReached = true;
        $this->intake->limitExceeded = true;

        $response = $this->intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);

        self::assertSame(429, $response->getStatusCode());
        self::assertSame(0, $parsed, 'a driver that confirms a payment by an API call must not be made to call out');
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->intake->memory->notes);
    }

    public function test_refilled_limit_lets_the_request_through_and_charges_a_refusal_once(): void
    {
        $this->intake->limitReached = true;

        $response = $this->intake->handle(
            self::ID,
            $this->request(['tx' => self::TX, 'amount' => '42.00', 'sign' => md5('forged')]),
            NotificationKind::Webhook,
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertCount(1, $this->intake->throttled, 'the attempt taken before parsing is the one a refusal costs');
    }

    public function test_valid_notification_within_the_limit_spends_nothing(): void
    {
        $response = $this->intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->intake->throttled);
    }

    /** @return iterable<string, array{0: ?string, 1: string, 2: bool}> */
    public static function currencies(): iterable
    {
        yield 'invoice without a currency, paid in the one the gateway was told' => [null, 'RUB', true];
        yield 'invoice without a currency, paid in another one' => [null, 'USD', false];
        yield 'invoice with a currency is left to the credit path' => ['EUR', 'USD', true];
    }

    #[DataProvider('currencies')]
    public function test_payment_currency_is_compared_with_what_the_gateway_was_told(
        ?string $invoiceCurrency,
        string $paidCurrency,
        bool $reachesCredit,
    ): void {
        $this->intake->invoice = $this->invoice($invoiceCurrency);

        $outcome = $this->intake->apply(
            GatewayEvent::paid(self::TX, Money::ofMajor('42.00', $paidCurrency), 'evt_1'),
            self::ID,
            'webhook',
        );

        self::assertSame($reachesCredit, $this->processor->credits !== []);
        self::assertSame($reachesCredit ? OutcomeStatus::Accepted : OutcomeStatus::Rejected, $outcome->status);
        self::assertSame($reachesCredit ? null : 'currency_mismatch', $outcome->reason);
    }

    public function test_refund_in_another_currency_than_the_gateway_was_told_is_refused(): void
    {
        $this->intake->invoice = $this->invoice(null);
        $this->intake->invoice->isPaid = true;

        $refund = static fn(string $currency, bool $total): GatewayEvent => $total
            ? GatewayEvent::refundedTotal(self::TX, Money::ofMajor('10.00', $currency))
            : GatewayEvent::refund(self::TX, Money::ofMajor('10.00', $currency), 're_' . $currency);

        self::assertSame(
            OutcomeStatus::Rejected,
            $this->intake->apply($refund('USD', false), self::ID, 'poll')->status,
        );
        self::assertSame(OutcomeStatus::Rejected, $this->intake->apply($refund('USD', true), self::ID, 'poll')->status);
        self::assertSame([], $this->processor->reversals);

        self::assertSame(
            OutcomeStatus::Accepted,
            $this->intake->apply($refund('RUB', false), self::ID, 'poll')->status,
        );
        self::assertCount(1, $this->processor->reversals);
    }

    public function test_refund_with_a_third_decimal_keeps_it(): void
    {
        $outcome = $this->intake->apply(
            GatewayEvent::refund(self::TX, Money::ofMinor(1234, 'KWD'), 're_1'),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        $reversal = $this->processor->reversals[0][0];
        self::assertSame([1234, 3], [$reversal->amountMinor, $reversal->places]);
    }

    public function test_failure_another_delivery_already_announced_is_not_announced_again(): void
    {
        $this->intake->invoice = $this->invoice(null);

        $dispatched = 0;
        $this->events->addListener(PaymentFailedEvent::NAME, static function () use (&$dispatched): void {
            $dispatched++;
        });

        // The other delivery of the same event got to the journal row first.
        $this->intake->memory->settledElsewhere = true;

        $outcome = $this->intake->apply(GatewayEvent::failed(self::TX, 'declined'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Ignored, $outcome->status);
        self::assertSame(0, $dispatched);
        self::assertSame([], $this->intake->audited);
        self::assertSame([['failed', 7, null]], $this->intake->recorded->calls, 'the invoice state is idempotent');
    }

    public function test_journal_keeps_what_a_replay_needs_to_rebuild_the_event(): void
    {
        $this->intake->apply(
            GatewayEvent::refundedTotal(self::TX, Money::ofMinor(3000, 'RUB'), null, 'partial'),
            self::ID,
            'poll',
        );

        self::assertTrue($this->intake->memory->rows[0]['cumulative']);
        self::assertSame('partial', $this->intake->memory->rows[0]['event_reason']);
    }

    private function signed(string $amount): Request
    {
        return $this->request([
            'tx' => self::TX,
            'amount' => $amount,
            'sign' => FakeNativeGateway::sign(self::TX, $amount, self::SECRET),
        ]);
    }

    /** @param array<string, string> $params */
    private function request(array $params): Request
    {
        return Request::create('/api/payments/' . self::ID . '/webhook', 'POST', $params, server: [
            'REMOTE_ADDR' => '198.51.100.7',
        ]);
    }

    public function test_taking_back_an_unpaid_invoice_is_ignored_not_refused(): void
    {
        $this->intake->invoice = $this->invoice(null);

        $outcome = $this->intake->apply(GatewayEvent::disputeLost(self::TX, 'rollback_1'), self::ID, 'webhook');

        self::assertSame([OutcomeStatus::Ignored, 'not_paid'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->processor->reversals);
    }

    private function invoice(?string $currency): PaymentInvoice
    {
        $invoice = new PaymentInvoice();
        $invoice->id = 7;
        $invoice->transactionId = self::TX;
        $invoice->gateway = self::ID;
        $invoice->isPaid = false;
        $invoice->currency = null;

        if ($currency !== null) {
            $invoice->currency = new Currency();
            $invoice->currency->code = $currency;
        }

        return $invoice;
    }
}
