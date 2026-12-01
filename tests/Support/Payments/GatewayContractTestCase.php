<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Payments;

use Flute\Core\Modules\Payments\Contracts\ChecksCredentials;
use Flute\Core\Modules\Payments\Contracts\GatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Psr7\Response as GatewayAnswer;

/**
 * Every gateway driver must pass this on the real payment path. Extend it, repeat #[RunTestsInSeparateProcesses] and #[PreserveGlobalState(false)], fill in the abstract methods.
 *
 * Invoices use currency(); settings() must let the driver take it.
 */
abstract class GatewayContractTestCase extends IntegrationTestCase
{
    protected const AMOUNT = '100.00';

    protected GatewaySandbox $sandbox;

    /** @return class-string<GatewayDriver> */
    abstract protected function driverClass(): string;

    /** @return array<string, mixed> valid settings; the secrets are made up for the test */
    abstract protected function settings(): array;

    /**
     * The gateway's "paid" notification for our invoice, signed with {@see settings()}.
     * Build it with `$this->sandbox->notification(...)`.
     */
    abstract protected function paidNotification(string $transactionId, string $amount, string $method): FluteRequest;

    abstract protected function forgedNotification(string $transactionId, string $amount): FluteRequest;

    protected function currency(): string
    {
        return GatewayCheckout::FALLBACK_CURRENCY;
    }

    /** Answers of the gateway API that start() needs, for a driver that calls it. */
    protected function startAnswers(): array
    {
        return [];
    }

    /** Answers of the gateway API that start() needs for the widget; the page's by default. */
    protected function widgetAnswers(): array
    {
        return $this->startAnswers();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for(
            $this->bootApp('/api/payments/contract/webhook', 'POST'),
            $this->driverClass(),
            // The owner chose the widget: only a driver that declares one keeps the setting.
            ['testMode' => false, GatewayCheckout::MODE => GatewayCheckout::MODE_WIDGET] + $this->settings(),
            $this->currency(),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->cleanup();
        }

        parent::tearDown();
    }

    public function test_definition_describes_the_gateway(): void
    {
        $definition = $this->sandbox->driver->definition();
        $declared = [];
        foreach ($definition->fields as $field) {
            $declared[$field->key] = $field;
        }

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_]{1,32}$/', $definition->id);
        self::assertTrue(
            $definition->supportsCurrency($this->currency()),
            'the contract test pays in ' . $this->currency(),
        );
        self::assertGreaterThanOrEqual(200, $definition->ackStatus);
        self::assertLessThan(300, $definition->ackStatus);

        foreach (array_keys($this->settings()) as $key) {
            if ($key === 'testMode') {
                continue;
            }

            self::assertArrayHasKey($key, $declared, "setting [{$key}] is not declared in definition()->fields");

            if (preg_match('/secret|password|token|private|sign|key$/i', (string) $key) === 1) {
                self::assertSame(
                    Field::SECRET,
                    $declared[$key]->type,
                    "[{$key}] reads like a credential: declare it Field::secret",
                );
            }
        }

        foreach ($declared as $key => $field) {
            if ($field->required) {
                self::assertArrayHasKey($key, $this->settings(), "settings() lacks the required [{$key}]");
            }
        }

        self::assertNotSame([], $this->secrets(), 'a gateway without a single secret setting cannot verify anything');
    }

    public function test_start_returns_a_checkout_that_leaks_no_secret(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $checkout = $this->sandbox->fakeHttp($this->startAnswers())->start($invoice);

        self::assertContains(
            $checkout->kind,
            [Checkout::REDIRECT, Checkout::FORM, Checkout::INSTRUCTIONS, Checkout::IFRAME, Checkout::SCRIPT],
        );

        if ($checkout->url !== null) {
            self::assertSame(
                'https',
                parse_url($checkout->url, PHP_URL_SCHEME),
                'outside test mode the payer leaves over https',
            );
        }

        $shown = urldecode((string) json_encode([
            $checkout->url,
            $checkout->fields,
            $checkout->lines,
            $checkout->qr,
            $checkout->argument,
        ]));
        foreach ($this->secrets() as $key => $secret) {
            self::assertStringNotContainsString($secret, $shown, "the secret [{$key}] is shown to the payer");
        }

        $sent = '';
        foreach ($this->sandbox->sentRequests() as $request) {
            $sent .= urldecode((string) $request->getUri() . ' ' . $request->getBody());
        }
        self::assertStringContainsString(
            (string) $invoice->transactionId,
            $shown . $sent,
            'the gateway must be told our invoice number',
        );
    }

    public function test_widget_comes_only_from_a_driver_that_declares_one_and_leaks_no_secret(): void
    {
        // A signed-in payer who filled in the payment page: the start is not refused for want of details.
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $invoice->payer = $invoice->user;
        $invoice->save();
        $payer = app(GatewayCheckout::class)->validatePayer($this->sandbox->driver->definition()->id, $this->payer());
        self::assertSame([], $payer['errors'], 'payer() must fill the payer fields the driver requires');
        $start = fn(): Checkout => $this->sandbox->fakeHttp($this->widgetAnswers())->start(
            $invoice,
            widget: true,
            payer: $payer['values'],
        );

        // A driver without `widget()` is never asked for one: the frame falls back to the page.
        if (!$this->sandbox->driver->definition()->widget) {
            self::assertNotSame(Checkout::WIDGET, $start()->kind, 'a widget the definition does not declare');

            return;
        }

        $checkout = $start();

        self::assertSame(Checkout::WIDGET, $checkout->kind);
        foreach ($checkout->origins as $origin) {
            self::assertMatchesRegularExpression('#^https://(\*\.)?[a-z0-9.-]+(:\d+)?$#', $origin);
        }
        self::assertStringContainsString('FluteWidget.start', $checkout->glue, 'the glue hands the widget to the page');

        $shown = urldecode((string) json_encode([$checkout->url, $checkout->argument, $checkout->glue]));
        foreach ($this->secrets() as $key => $secret) {
            self::assertStringNotContainsString($secret, $shown, "the secret [{$key}] is shown to the payer");
        }

        $sent = '';
        foreach ($this->sandbox->sentRequests() as $request) {
            $sent .= urldecode((string) $request->getUri() . ' ' . $request->getBody());
        }
        // A gateway may pack the order into base64 (signed data): look inside too.
        $packed = array_map(static fn(mixed $value): string => is_string($value)
            ? (string) base64_decode($value, true)
            : '', $checkout->argument);
        self::assertStringContainsString((string) $invoice->transactionId, $shown . $sent . implode(' ', $packed));
    }

    public function test_paid_notification_credits_once_and_is_answered_as_declared(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $tx = (string) $invoice->transactionId;
        $definition = $this->sandbox->driver->definition();

        $first = $this->sandbox->deliver($this->paidNotification($tx, static::AMOUNT, 'POST'));

        self::assertSame($definition->ackStatus, $first->getStatusCode());
        self::assertSame($definition->ackBody, $first->getContent());
        self::assertStringStartsWith($definition->ackContentType, (string) $first->headers->get('Content-Type'));
        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame((float) static::AMOUNT, $this->sandbox->balance($invoice));

        $repeat = $this->sandbox->deliver($this->paidNotification($tx, static::AMOUNT, 'POST'));

        self::assertSame(
            $first->getStatusCode(),
            $repeat->getStatusCode(),
            'a repeat is answered like the first delivery',
        );
        self::assertSame($first->getContent(), $repeat->getContent());
        self::assertSame((float) static::AMOUNT, $this->sandbox->balance($invoice));
        self::assertSame(
            1,
            $this->sandbox->ledgerRows($invoice),
            'one top-up, however often the gateway repeats itself',
        );
    }

    public function test_payment_of_the_started_gateway_payment_is_credited(): void
    {
        $invoice = $this->startedInvoice(static::AMOUNT);
        $started = db()
            ->select('external_id')
            ->from('payment_invoices')
            ->where('id', $invoice->id)
            ->run()
            ->fetchColumn();

        $this->sandbox->deliver($this->paidNotification((string) $invoice->transactionId, static::AMOUNT, 'POST'));

        self::assertTrue(
            $this->sandbox->isPaid($invoice),
            'the payment start() recorded (' . var_export($started, true) . ') must be credited',
        );
    }

    /** A bare amount from a gateway of several currencies could be any of them: the site's own currency row is named. */
    public function test_paid_notification_credits_an_invoice_that_names_its_currency(): void
    {
        $invoice = $this->sandbox->inCurrencyRow($this->sandbox->invoice(static::AMOUNT));

        $this->sandbox->deliver($this->paidNotification((string) $invoice->transactionId, static::AMOUNT, 'POST'));

        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame((float) static::AMOUNT, $this->sandbox->balance($invoice));
    }

    public function test_forged_signature_is_refused_and_nothing_is_credited(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);

        $response = $this->sandbox->deliver($this->forgedNotification(
            (string) $invoice->transactionId,
            static::AMOUNT,
        ));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertNotSame($this->sandbox->driver->definition()->ackBody, $response->getContent());
        $this->assertNothingCredited($invoice);
    }

    /** An open-amount gateway is held to the site's minimum instead of to the invoice. */
    public function test_signed_amount_below_the_invoice_is_refused(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        if ($this->sandbox->driver->definition()->openAmount) {
            $this->sandbox->minimum(static::AMOUNT);
        }

        $response = $this->sandbox->deliver($this->paidNotification((string) $invoice->transactionId, '1.00', 'POST'));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        $this->assertNothingCredited($invoice);
    }

    public function test_open_amount_credits_what_the_gateway_reports(): void
    {
        if (!$this->sandbox->driver->definition()->openAmount) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $more = (string) ( (int) static::AMOUNT * 2 );

        $response = $this->sandbox->deliver($this->paidNotification((string) $invoice->transactionId, $more, 'POST'));

        self::assertLessThan(400, $response->getStatusCode());
        self::assertSame((float) $more, $this->sandbox->balance($invoice));
    }

    public function test_get_is_taken_only_when_the_definition_says_so(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $definition = $this->sandbox->driver->definition();

        $response = $this->sandbox->deliver($this->paidNotification(
            (string) $invoice->transactionId,
            static::AMOUNT,
            'GET',
        ));

        if ($definition->allowsGet) {
            self::assertSame($definition->ackBody, $response->getContent());
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            self::assertTrue($this->sandbox->isPaid($invoice));

            return;
        }

        self::assertSame(405, $response->getStatusCode());
        $this->assertNothingCredited($invoice);
    }

    public function test_journal_keeps_no_secret(): void
    {
        $invoice = $this->sandbox->invoice(static::AMOUNT);
        $tx = (string) $invoice->transactionId;

        $this->sandbox->deliver($this->paidNotification($tx, static::AMOUNT, 'POST'));
        $this->sandbox->deliver($this->forgedNotification($tx, static::AMOUNT));

        $journal = $this->sandbox->journal();

        self::assertStringContainsString('processed', $journal);
        self::assertStringContainsString('rejected', $journal);
        foreach ($this->secrets() as $key => $secret) {
            self::assertStringNotContainsString($secret, $journal, "the journal holds the secret [{$key}]");
        }
    }

    public function test_reason_of_a_refused_key_check_quotes_no_setting(): void
    {
        $driver = $this->sandbox->driver;

        if (!$driver instanceof ChecksCredentials) {
            $this->expectNotToPerformAssertions();

            return;
        }

        // A gateway that echoes everything it was sent in its refusal.
        $echo = (string) json_encode(['error' => 'invalid credentials', 'sent' => $this->settings()]);
        $this->sandbox->fakeHttp(array_fill(0, 5, new GatewayAnswer(401, [], $echo)));

        $reason = (string) $driver->check($this->sandbox->context());

        foreach ($this->settings() as $key => $value) {
            if (is_string($value) && strlen($value) >= 4) {
                self::assertStringNotContainsString($value, $reason, "the reason quotes the setting [{$key}]");
            }
        }
    }

    /** @return array<string, string> what the payer types into the payment page for the driver's payer fields */
    protected function payer(): array
    {
        return [];
    }

    /** An invoice the payer has started paying, as start() leaves it; a driver that needs payer data overrides it. */
    protected function startedInvoice(string $amount): \Flute\Core\Database\Entities\PaymentInvoice
    {
        $invoice = $this->sandbox->invoice($amount);
        $this->sandbox->fakeHttp($this->startAnswers())->start($invoice);

        return $invoice;
    }

    /** @return array<string, string> values of the settings the definition declares secret */
    protected function secrets(): array
    {
        $secrets = [];
        foreach ($this->sandbox->driver->definition()->fields as $field) {
            $value = $this->settings()[$field->key] ?? null;
            if ($field->type === Field::SECRET && is_string($value) && $value !== '') {
                $secrets[$field->key] = $value;
            }
        }

        return $secrets;
    }

    protected function assertNothingCredited(\Flute\Core\Database\Entities\PaymentInvoice $invoice): void
    {
        self::assertFalse($this->sandbox->isPaid($invoice));
        self::assertSame(0.0, $this->sandbox->balance($invoice));
        self::assertSame(0, $this->sandbox->ledgerRows($invoice));
    }
}
