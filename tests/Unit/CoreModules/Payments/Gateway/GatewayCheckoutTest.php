<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\RecordingStates;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

require_once __DIR__ . '/Fixtures/helpers.php';

final class GatewayCheckoutTest extends FluteTestCase
{
    private FakeNativeGateway $driver;

    private GatewayCheckout $checkout;

    private RecordingStates $states;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeNativeGateway();
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->checkout = new GatewayCheckout(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            new GatewayPaymentDataBuilder(),
            $this->states = new RecordingStates(),
        );
    }

    public function test_driver_receives_the_fee_inclusive_amount_in_the_invoice_currency(): void
    {
        $context = null;
        $this->driver->starter = static function (PaymentRequest $p, GatewayContext $ctx) use (&$context): Checkout {
            $context = $ctx;

            return Checkout::redirect('https://pay.example.test/')->externalId('pi_1');
        };

        $result = $this->checkout->start($this->invoice(1000.0, 10.0, 'USD'), $this->gateway(fee: 5.0), [
            'phone' => '1',
        ]);

        $request = $this->driver->started;
        self::assertNotNull($request);
        self::assertSame('tx_100', $request->transactionId);
        self::assertSame(1050, $request->amount->minor, 'originalAmount 10.00 USD + 5% fee, not the balance amount');
        self::assertSame('USD', $request->amount->currency);
        self::assertSame('ru', $request->locale);
        self::assertSame('payer@example.test', $request->payerEmail);
        self::assertSame('203.0.113.7', $request->payerIp);
        self::assertSame(['phone' => '1'], $request->payer);
        self::assertStringContainsString('tx_100', $request->description);
        self::assertSame('pi_1', $result->externalId);
        self::assertSame([['pending', 7, 'pi_1']], $this->states->calls, 'the invoice remembers the gateway payment');
        self::assertInstanceOf(GatewayContext::class, $context);
        self::assertSame('s3cr3t', $context->settings->string('secret'));
        self::assertSame('https://site.test/api/payments/FakeNative/webhook', $context->urls->webhook());
        self::assertSame('https://site.test/lk/success?invoice=tx_100', $context->urls->success('tx_100'));
        self::assertSame('https://site.test/lk/fail?invoice=tx_100', $context->urls->fail('tx_100'));
    }

    public function test_invoice_without_a_currency_is_charged_in_balance_units(): void
    {
        $this->checkout->start($this->invoice(250.0, 250.0, null), $this->gateway());

        self::assertSame(25000, $this->driver->started?->amount->minor);
        self::assertNull($this->driver->started?->payerEmail, 'a guest payer has no email to pass on');
    }

    /** @return iterable<string, array{0: Checkout}> */
    public static function kinds(): iterable
    {
        yield 'redirect' => [Checkout::redirect('https://pay.example.test/')];
        yield 'form' => [Checkout::form('https://pay.example.test/', ['a' => '1'])];
        yield 'instructions' => [Checkout::instructions(
            [['label' => 'IBAN', 'value' => 'X1']],
            null,
            new DateTimeImmutable('+1 hour'),
        )];
        yield 'iframe' => [Checkout::iframe('https://widget.example.test/')];
    }

    #[DataProvider('kinds')]
    public function test_every_checkout_kind_is_returned_as_the_driver_built_it(Checkout $expected): void
    {
        $this->driver->starter = static fn(): Checkout => $expected;

        self::assertSame($expected, $this->checkout->start($this->invoice(), $this->gateway()));
    }

    public function test_gateway_refusal_reaches_the_caller(): void
    {
        $this->driver->starter = static fn(): never => throw new GatewayException('Try another card');

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Try another card');

        $this->checkout->start($this->invoice(), $this->gateway());
    }

    /** @return iterable<string, array{0: string, 1: bool, 2: bool, 3: string}> */
    public static function unavailable(): iterable
    {
        yield 'disabled gateway' => ['FakeNative', false, false, 'FakeNative'];
        yield 'paid invoice' => ['FakeNative', true, true, 'FakeNative'];
        yield 'invoice of another gateway' => ['FakeNative', true, false, 'Other'];
        yield 'no driver for the gateway' => ['Legacy', true, false, 'Legacy'];
    }

    #[DataProvider('unavailable')]
    public function test_payment_does_not_start(
        string $adapter,
        bool $enabled,
        bool $paid,
        string $invoiceGateway,
    ): void {
        $invoice = $this->invoice();
        $invoice->gateway = $invoiceGateway;
        $invoice->isPaid = $paid;

        try {
            $this->checkout->start($invoice, $this->gateway($adapter, $enabled));
            self::fail('The payment must not start');
        } catch (PaymentException) {
            self::assertNull($this->driver->started);
        }
    }

    public function test_payer_fields_are_validated_before_the_driver_sees_them(): void
    {
        $this->driver->definition = GatewayDefinition::make('FakeNative')->payerFields(
            Field::text('phone')->required(),
            Field::number('age'),
            Field::select('bank', ['a' => 'x.a', 'b' => 'x.b'])->required(),
            Field::text('note'),
        );

        self::assertCount(4, $this->checkout->payerFields('FakeNative'));
        self::assertSame([], $this->checkout->payerFields('Unknown'));

        $ok = $this->checkout->validatePayer('FakeNative', [
            'phone' => ' +351 900 000 000 ',
            'age' => '30',
            'bank' => 'b',
            'note' => '',
            'unknown' => 'dropped',
        ]);

        self::assertSame(['phone' => '+351 900 000 000', 'age' => '30', 'bank' => 'b'], $ok['values']);
        self::assertSame([], $ok['errors']);

        $bad = $this->checkout->validatePayer('FakeNative', [
            'phone' => ['array'],
            'age' => 'abc',
            'bank' => 'c',
            'note' => str_repeat('n', 256),
        ]);

        self::assertSame([], $bad['values']);
        self::assertSame(
            [
                'phone' => 'lk.pay.field_required',
                'age' => 'lk.pay.field_invalid',
                'bank' => 'lk.pay.field_invalid',
                'note' => 'lk.pay.field_invalid',
            ],
            $bad['errors'],
        );
    }

    public function test_payer_values_are_typed_trimmed_and_bounded_in_characters(): void
    {
        $this->driver->definition = GatewayDefinition::make('FakeNative')->payerFields(
            Field::number('age'),
            Field::toggle('save'),
            Field::text('name'),
        );

        $ok = $this->checkout->validatePayer('FakeNative', [
            'age' => 30,
            'save' => '0',
            'name' => str_repeat('ж', 255),
        ]);
        self::assertSame(['age' => '30', 'save' => '0', 'name' => str_repeat('ж', 255)], $ok['values']);
        self::assertSame([], $ok['errors']);

        $bad = $this->checkout->validatePayer('FakeNative', ['save' => 'yes']);
        self::assertSame(['save' => 'lk.pay.field_invalid'], $bad['errors']);
    }

    public function test_the_driver_is_told_whether_the_payer_is_signed_in_and_in_the_widget(): void
    {
        $this->driver->definition = $this->driver->definition()->widget();
        $widgetGateway = $this->gateway();
        $widgetGateway->additional = (string) json_encode([
            'secret' => 's3cr3t',
            GatewayCheckout::MODE => GatewayCheckout::MODE_WIDGET,
        ]);

        $this->checkout->start($this->invoice(), $widgetGateway);
        self::assertSame(
            [true, false],
            [$this->driver->started?->signedIn, $this->driver->started?->widget],
            'no widget unless asked',
        );

        $this->checkout->start($this->invoice(), $widgetGateway, widget: true);
        $inWidget = $this->driver->started?->widget;
        self::assertTrue($inWidget);

        $this->checkout->start($this->invoice(250.0, 250.0, null), $this->gateway(), widget: true);
        self::assertSame(
            [false, false],
            [$this->driver->started?->signedIn, $this->driver->started?->widget],
            'the owner did not choose the widget',
        );
    }

    public function test_the_currency_code_is_read_trimmed_and_the_https_scheme_case_blind(): void
    {
        $this->driver->starter = static fn(): Checkout => Checkout::redirect('HTTPS://pay.example.test/');

        $this->checkout->start($this->invoice(100.0, 100.0, ' eur '), $this->gateway());

        self::assertSame('EUR', $this->driver->started?->amount->currency);
    }

    public function test_currency_the_gateway_does_not_declare_never_reaches_the_driver(): void
    {
        $this->driver->definition = $this->driver->definition()->currencies('USD', 'EUR');

        try {
            $this->checkout->start($this->invoice(100.0, 100.0, 'RUB'), $this->gateway());
            self::fail('the gateway does not take RUB');
        } catch (PaymentException $e) {
            self::assertStringContainsString('lk.pay.currency_unsupported', $e->getMessage());
            self::assertStringContainsString('RUB', $e->getMessage());
        }

        self::assertNull($this->driver->started);
        self::assertSame([], $this->states->calls);

        $driver = $this->driver;
        $this->checkout->start($this->invoice(100.0, 100.0, 'eur'), $this->gateway());
        self::assertSame('EUR', $driver->started?->amount->currency);
    }

    public function test_invoice_without_a_currency_needs_a_gateway_that_takes_the_fallback_one(): void
    {
        $this->driver->definition = $this->driver->definition()->currencies('USD');

        $this->expectException(PaymentException::class);

        $this->checkout->start($this->invoice(250.0, 250.0, null), $this->gateway());
    }

    /** @return iterable<string, array{0: string}> */
    public static function nonIsoCodes(): iterable
    {
        yield 'stablecoin ticker' => ['USDT'];
        yield 'two letters' => ['RU'];
        yield 'digits' => ['643'];
    }

    #[DataProvider('nonIsoCodes')]
    public function test_currency_code_that_is_not_iso_is_a_readable_refusal_not_a_crash(string $code): void
    {
        try {
            $this->checkout->start($this->invoice(100.0, 100.0, $code), $this->gateway());
            self::fail('a non-ISO code cannot be told to a gateway');
        } catch (PaymentException $e) {
            self::assertStringContainsString('lk.pay.currency_unsupported', $e->getMessage());
        }

        self::assertNull($this->driver->started);
    }

    /** @return iterable<string, array{0: Checkout}> */
    public static function plainHttp(): iterable
    {
        yield 'redirect' => [Checkout::redirect('http://pay.example.test/')];
        yield 'form' => [Checkout::form('http://pay.example.test/', ['a' => '1'])];
        yield 'iframe' => [Checkout::iframe('http://widget.example.test/')];
    }

    #[DataProvider('plainHttp')]
    public function test_plain_http_checkout_is_refused_outside_test_mode(Checkout $checkout): void
    {
        $this->driver->starter = static fn(): Checkout => $checkout;

        self::assertSame($checkout, $this->checkout->start($this->invoice(), $this->gateway(testMode: true)));

        $this->states->calls = [];
        $this->expectException(PaymentException::class);

        try {
            $this->checkout->start($this->invoice(), $this->gateway());
        } finally {
            self::assertSame([], $this->states->calls, 'the invoice does not become pending on a refused checkout');
        }
    }

    public function test_payer_still_reaches_the_gateway_when_the_state_cannot_be_saved(): void
    {
        $this->states->throw = new RuntimeException('database is gone');

        $result = $this->checkout->start($this->invoice(), $this->gateway());

        self::assertSame(Checkout::REDIRECT, $result->kind);
    }

    public function test_refused_start_leaves_the_invoice_state_alone(): void
    {
        try {
            $this->checkout->start($this->invoice(), $this->gateway(enabled: false));
            self::fail('a disabled gateway must not start a payment');
        } catch (PaymentException) {
            self::assertSame([], $this->states->calls);
        }
    }

    private function invoice(float $amount = 100.0, float $original = 100.0, ?string $currency = 'RUB'): PaymentInvoice
    {
        $invoice = new PaymentInvoice();
        $invoice->id = 7;
        $invoice->transactionId = 'tx_100';
        $invoice->gateway = 'FakeNative';
        $invoice->amount = $amount;
        $invoice->originalAmount = $original;
        $invoice->isPaid = false;
        $invoice->currency = null;
        $invoice->payer = null;

        if ($currency !== null) {
            $invoice->currency = new Currency();
            $invoice->currency->code = $currency;
            $invoice->payer = new User();
            $invoice->payer->email = 'payer@example.test';
        }

        return $invoice;
    }

    private function gateway(
        string $adapter = 'FakeNative',
        bool $enabled = true,
        float $fee = 0.0,
        bool $testMode = false,
    ): PaymentGateway {
        $gateway = new PaymentGateway();
        $gateway->adapter = $adapter;
        $gateway->enabled = $enabled;
        $gateway->fee = $fee;
        $gateway->additional = (string) json_encode(['secret' => 's3cr3t', 'testMode' => $testMode]);

        return $gateway;
    }
}
