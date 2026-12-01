<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Payments;

use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Contracts\GatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayHttp;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A gateway driver on the real payment path of a booted application: the gateway row
 * is saved the way the admin saves it, notifications go through GatewayIntake, money
 * through the credit path. Nothing reaches the network. Call {@see cleanup()} when done.
 */
final class GatewaySandbox
{
    /** A documentation address: no gateway allowlist holds it. */
    public const DEFAULT_IP = '198.51.100.20';

    public readonly string $id;

    public readonly GatewayDriver $driver;

    public readonly PaymentGateway $gateway;

    /** @var list<array{request: RequestInterface}> */
    private array $sent = [];

    /** @var list<string> */
    private array $transactions = [];

    /** @var list<string> */
    private array $emails = [];

    /** @var array<string, true> */
    private array $addresses = [];

    /** @var list<int> currency rows this sandbox created */
    private array $currencies = [];

    /**
     * @param class-string<GatewayDriver> $driverClass
     * @param array<string, mixed> $settings setting key => value, as the admin form would post them
     */
    private function __construct(
        private readonly App $app,
        string $driverClass,
        private readonly array $settings,
        private readonly string $currency,
    ) {
        $app->get(DatabaseConnection::class)->getOrm();

        $this->driver = $app->get($driverClass);
        $this->id = $this->driver->definition()->id;
        // An active module has already registered its driver; a second entry is a duplicate id.
        $surfaces = $app->get(SurfaceRegistry::class);
        $known = array_filter(
            $surfaces->providersAs(SurfaceKeys::PAYMENT_GATEWAY, GatewayDriver::class),
            static fn(GatewayDriver $driver): bool => $driver instanceof $driverClass,
        );
        if ($known === []) {
            $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);
        }

        $this->dropGateway();

        $input = ['adapter' => $this->id, 'name' => 'PHPUnit ' . $this->id, 'enabled' => '1', 'currencies' => []];
        foreach ($settings as $key => $value) {
            $input['settings__' . $key] = $value;
        }

        [$gateway, $errors] = ( new GatewaySaver() )->create($input);
        if (!$gateway instanceof PaymentGateway) {
            throw new RuntimeException('The gateway did not accept its test settings: ' . json_encode($errors));
        }

        $this->gateway = $gateway;
    }

    /**
     * @param class-string<GatewayDriver> $driverClass
     * @param array<string, mixed> $settings
     * @param string $currency of the invoices; the fallback currency leaves them without one
     */
    public static function for(
        App $app,
        string $driverClass,
        array $settings,
        string $currency = GatewayCheckout::FALLBACK_CURRENCY,
    ): self {
        return new self($app, $driverClass, $settings, $currency);
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return $this->settings;
    }

    public function context(): GatewayContext
    {
        return $this->app->get(GatewayRegistry::class)->context($this->gateway);
    }

    /**
     * A user with an empty balance and an unpaid invoice of this gateway (or of
     * `$gatewayId`), in the sandbox currency (or `$currency`) at rate 1.
     */
    public function invoice(
        string $amount = '100.00',
        ?string $gatewayId = null,
        ?string $currency = null,
    ): PaymentInvoice {
        $user = new User();
        $user->name = 'PHPUnit Sandbox';
        $user->email = $this->emails[] = 'phpunit_sandbox_' . bin2hex(random_bytes(8)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = $gatewayId ?? $this->id;
        $invoice->transactionId = $this->transactions[] = 'phpunit_sandbox_' . bin2hex(random_bytes(8));
        $invoice->amount = (float) $amount;
        $invoice->originalAmount = (float) $amount;
        $invoice->promoCode = null;
        $invoice->currency = $this->currencyRow($currency ?? $this->currency);
        $invoice->isPaid = false;
        $invoice->save();

        return $invoice;
    }

    public function minimum(string $amount): self
    {
        $this->gateway->minimumAmount = (float) $amount;
        $this->gateway->save();

        return $this;
    }

    /**
     * Answers of the gateway API, in order, instead of the network.
     *
     * @param list<ResponseInterface|\Throwable> $responses
     */
    public function fakeHttp(array $responses): self
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));

        $this->app->get(GatewayRegistry::class)->httpUsing(
            static fn(string $id): GatewayHttp => new GatewayHttp('payments.' . $id, new OutboundHttp(), $stack),
        );

        return $this;
    }

    /** @return list<RequestInterface> what the driver sent to the gateway API */
    public function sentRequests(): array
    {
        return array_map(static fn(array $entry): RequestInterface => $entry['request'], $this->sent);
    }

    /**
     * @param bool $widget the payer is in the site's widget frame (the gateway row opens a widget)
     * @param array<string, string> $payer the payer fields as the payment page accepted them
     */
    public function start(PaymentInvoice $invoice, bool $widget = false, array $payer = []): Checkout
    {
        // The payer's request: a CLI boot has no client address to hand to the driver.
        $this->app->bind(FluteRequest::class, FluteRequest::create('/payment/' . $invoice->transactionId, server: [
            'REMOTE_ADDR' => '203.0.113.7',
        ]));

        return $this->app->get(GatewayCheckout::class)->start($invoice, $this->gateway, $payer, $widget);
    }

    /**
     * @param array<string, scalar> $fields form fields (query parameters of a GET)
     * @param string $body raw body, for a gateway that signs it
     * @param array<string, string> $headers
     */
    public function notification(
        array $fields = [],
        string $method = 'POST',
        string $body = '',
        array $headers = [],
        string $ip = self::DEFAULT_IP,
    ): FluteRequest {
        $server = ['REMOTE_ADDR' => $ip];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->addresses[$ip] = true;

        return FluteRequest::create(
            '/api/payments/' . $this->id . '/webhook',
            $method,
            $fields,
            server: $server,
            content: $body !== '' ? $body : null,
        );
    }

    /** The whole intake: limits, parse(), journal, credit, the driver's own answer. */
    public function deliver(FluteRequest $request, NotificationKind $kind = NotificationKind::Webhook): Response
    {
        return $this->app->get(GatewayIntake::class)->handle($this->id, $request, $kind);
    }

    /** An already verified event, as polling or a refund from the site applies it. */
    public function apply(GatewayEvent $event, string $origin = 'webhook'): WebhookOutcome
    {
        return $this->app->get(GatewayIntake::class)->apply($event, $this->id, $origin);
    }

    public function isPaid(PaymentInvoice $invoice): bool
    {
        return (bool) $this->invoiceRow($invoice)['is_paid'];
    }

    public function balance(PaymentInvoice $invoice): float
    {
        $row = db()
            ->select('balance')
            ->from('users')
            ->where('id', (int) $this->invoiceRow($invoice)['user_id'])
            ->fetchAll();

        return round((float) $row[0]['balance'], 2);
    }

    /** @return int ledger rows of the invoice's user: one top-up is one row */
    public function ledgerRows(PaymentInvoice $invoice): int
    {
        return count(
            BalanceHistory::query()
                ->where(['user_id' => (int) $this->invoiceRow($invoice)['user_id']])
                ->fetchAll(),
        );
    }

    public function journal(): string
    {
        return (string) json_encode(
            db()->select()->from('payment_webhook_events')->where('gateway', $this->id)->fetchAll(),
        );
    }

    public function cleanup(): void
    {
        $db = db();

        foreach ($this->transactions as $tx) {
            $db->delete('audit_logs', ['entity_id' => $tx])->run();
            foreach ($db->select('id')->from('payment_invoices')->where('transaction_id', $tx)->fetchAll() as $row) {
                $db->delete('payment_reversals', ['invoice_id' => (int) $row['id']])->run();
                $db->delete('payment_chargebacks', ['invoice_id' => (int) $row['id']])->run();
            }
            $db->delete('payment_invoices', ['transaction_id' => $tx])->run();
        }
        foreach ($this->emails as $email) {
            foreach ($db->select('id')->from('users')->where('email', $email)->fetchAll() as $row) {
                $db->delete('balance_histories', ['user_id' => (int) $row['id']])->run();
                $db->delete('users', ['id' => (int) $row['id']])->run();
            }
        }
        // The invalid-attempt buckets of this run must not answer 429 to the next one.
        foreach (array_keys($this->addresses) as $ip) {
            self::refillInvalidAttempts($this->id, (string) $ip);
        }

        $this->dropGateway();
        foreach ($this->currencies as $id) {
            $db->delete('currencies', ['id' => $id])->run();
            cache()->delete('flute.currencies');
        }
        $this->app->get(GatewayRegistry::class)->httpUsing(null);
    }

    /**
     * Refills the invalid-attempt bucket (in the database, 5 a minute) shared by tests, else the next file meets 429. The row is kept: racing workers collide on its key.
     */
    public static function refillInvalidAttempts(string $gatewayId, string $ip): void
    {
        $key = base64_encode(hash('sha256', "units\n12\npayments.webhook.invalid." . $gatewayId . "\n" . $ip, true));
        db()->update('buckets', ['tokens' => 1000 * 12], ['id' => $key])->run();
    }

    /** The invoice in a currency row of its own, as a site with that currency keeps it (the fallback one too). */
    public function inCurrencyRow(PaymentInvoice $invoice): PaymentInvoice
    {
        if ($invoice->currency === null) {
            $invoice->currency = $this->currencyRow($this->currency, true);
            $invoice->save();
        }

        return $invoice;
    }

    /** The site's currency row of `$code`; one the site lacks is made and removed on cleanup. */
    public function currencyOf(string $code): Currency
    {
        return $this->currencyRow($code, always: true) ?? throw new RuntimeException('no currency ' . $code);
    }

    private function currencyRow(string $code, bool $always = false): ?Currency
    {
        if ($code === GatewayCheckout::FALLBACK_CURRENCY && !$always) {
            return null;
        }

        $currency = Currency::findOne(['code' => $code]);
        if ($currency === null) {
            $currency = new Currency();
            $currency->code = $code;
            $currency->minimum_value = 1.0;
            $currency->exchange_rate = 1.0;
            $currency->save();
            $this->currencies[] = $currency->id;
        }

        return $currency;
    }

    /** @return array<string, mixed> */
    private function invoiceRow(PaymentInvoice $invoice): array
    {
        $rows = db()
            ->select()
            ->from('payment_invoices')
            ->where('transaction_id', (string) $invoice->transactionId)
            ->fetchAll();

        return $rows[0] ?? throw new RuntimeException('The invoice is gone');
    }

    private function dropGateway(): void
    {
        $db = db();
        $db->delete('payment_webhook_events', ['gateway' => $this->id])->run();

        foreach ($db->select('id')->from('payment_gateways')->where('adapter', $this->id)->fetchAll() as $row) {
            $db->delete('currency_payment_gateways', ['paymentGateway_id' => (int) $row['id']])->run();
            $db->delete('payment_gateways', ['id' => (int) $row['id']])->run();
        }

        cache()->delete('flute.payment_gateways');
        // Cached currencies carry their gateways.
        cache()->delete('flute.currencies');
    }
}
