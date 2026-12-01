<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Events\AfterPaymentCreatedEvent;
use Flute\Core\Modules\Payments\Events\BeforeInvoiceCreatedEvent;
use Flute\Core\Modules\Payments\Events\BeforePaymentEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Support\ElapsedTime;
use InvalidArgumentException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/**
 * Builds a PaymentInvoice without processing the payment; one transaction()->run() persists it.
 */
class InvoiceCreator
{
    /** 10 000 000.00 of the payer's currency. */
    private const MAX_ORIGINAL_MINOR = 1_000_000_000;

    /** 99 999 999.99 balance units: what a decimal(10,2) column holds. */
    public const MAX_AMOUNT_MINOR = 9_999_999_999;

    protected EventDispatcher $dispatcher;

    public function __construct(EventDispatcher $eventDispatcher)
    {
        $this->dispatcher = $eventDispatcher;
    }

    /**
     * @param string      $gatewayName  Name of the payment gateway.
     * @param int|float   $amount       Amount to be paid.
     * @param string|null $promo        Promo code, if any.
     * @param string|null $currencyCode Currency code, if any.
     * @param User|null   $recipient    Account to credit when it is not the payer (guest top-up).
     * @param string|null $recipientSource How the recipient was named, `<resolver>:<value>`.
     *
     * @throws PaymentException
     * @return PaymentInvoice The created invoice.
     */
    public function create(
        string $gatewayName,
        $amount,
        ?string $promo = null,
        ?string $currencyCode = null,
        ?User $recipient = null,
        ?string $recipientSource = null,
        ?string $method = null,
    ): PaymentInvoice {
        $gateway = PaymentGateway::findOne([
            'adapter' => $gatewayName,
        ]);

        if (!$gateway) {
            throw new PaymentException("Gateway {$gatewayName} wasn't found");
        }

        if ($gateway->enabled == false) {
            throw new PaymentException("Gateway {$gatewayName} is disabled");
        }

        $this->dispatcher->dispatch(new BeforePaymentEvent($amount, $promo), BeforePaymentEvent::NAME);

        $event = $this->dispatcher->dispatch(
            // No request input rides along: `additional` holds only what a listener puts there on purpose.
            new BeforeInvoiceCreatedEvent($gatewayName, $amount, $promo, $currencyCode),
            BeforeInvoiceCreatedEvent::NAME,
        );

        $amount = $event->getAmount();
        $promo = $event->getPromo();
        $currencyCode = $event->getCurrencyCode();

        try {
            $originalMinor = is_int($amount) || is_float($amount) || is_string($amount) ? Minor::of($amount) : 0;
        } catch (InvalidArgumentException) {
            throw new PaymentException('Payment amount must be a number');
        }

        if ($originalMinor <= 0) {
            throw new PaymentException('Payment amount must be positive');
        }

        if ($originalMinor > self::MAX_ORIGINAL_MINOR) {
            throw new PaymentException('Payment amount exceeds maximum limit');
        }

        $invoiceMinor = $originalMinor;
        [$user, $payer] = PaymentRecipients::parties($recipient, user()->getCurrentUser());
        $currency = null;

        $invoice = new PaymentInvoice();

        // The payment method is checked by the caller against the gateway's enabled ones and again at start.
        // A method's own fee and bonus are kept with the invoice: checkout and credit use what the payer saw.
        $additional =
            $event->getAdditionalData()
            + ( $method !== null ? ['method' => $method] : [] )
            + PaymentMethods::stamp($gateway, $method);
        if ($additional !== []) {
            $invoice->setAdditional($additional);
        }

        if (!empty($currencyCode)) {
            $currency = $this->getCurrency($gateway, $invoice, $currencyCode);
            if ($currency) {
                $invoiceMinor = $this->convertAmountToCurrency($originalMinor, $currency);
                $invoice->exchangeRate = $currency->exchange_rate;
            } else {
                throw new PaymentException("Currency {$currencyCode} is not supported by the gateway.");
            }
        }

        $invoice->originalAmount = Minor::major($originalMinor);
        $invoice->amount = Minor::major($invoiceMinor);

        $invoice->promoCode = $promo ? payments()->promo()->get($promo) : null;
        $invoice->gateway = $gateway->adapter;
        $invoice->transactionId = $this->generateTransactionId(
            self::driverTail(payments(), $gateway->adapter),
            $gateway->adapter,
        );
        $invoice->isPaid = false;
        $invoice->status = InvoiceStates::CREATED;
        $invoice->expiresAt = $this->expiresAt($gateway->adapter);
        $invoice->user = $user;
        $invoice->payer = $payer;
        $invoice->recipientSource = $recipient !== null ? $recipientSource : null;
        $invoice->currency = $currency;

        $this->dispatcher->dispatch(new AfterPaymentCreatedEvent($invoice), AfterPaymentCreatedEvent::NAME);

        transaction($invoice)->run();

        // Only the payer hears about an unpaid invoice: a guest can name any
        // account, and the credited user must not be spammed with invoices.
        if ($payer !== null && function_exists('notify')) {
            try {
                notify('core.invoice_created', $payer, [
                    'amount' => number_format($invoice->originalAmount, 2),
                    'gateway' => $invoice->gateway,
                    'transaction_id' => $invoice->transactionId,
                ]);
            } catch (Throwable $e) {
                logs()->error('Notification [core.invoice_created] failed: ' . $e->getMessage());
            }
        }

        return $invoice;
    }

    /** The term the gateway's driver names, else the site-wide one. */
    protected function expiresAt(string $adapter): DateTimeImmutable
    {
        $minutes = self::driverTerm(payments(), $adapter) ?? max(1, (int) config('lk.invoice_ttl_minutes', 1440));

        return ElapsedTime::shift(new DateTimeImmutable(), $minutes * 60);
    }

    /** @param object $payments the payments() facade */
    private static function driverTail(object $payments, string $adapter): int
    {
        try {
            return $payments instanceof GatewayInitializer
                ? $payments->gateways()->definition($adapter)->uniqueIdTail ?? 0
                : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /** @param object $payments the payments() facade; a test double of it has no gateway registry */
    private static function driverTerm(object $payments, string $adapter): ?int
    {
        try {
            return $payments instanceof GatewayInitializer
                ? $payments->gateways()->definition($adapter)?->invoiceTtlMinutes
                : null;
        } catch (Throwable) {
            // Two drivers claim the gateway: the payment is refused at start anyway.
            return null;
        }
    }

    /**
     * Collisions are astronomically unlikely but a duplicate transaction id
     * would credit the wrong invoice on webhook lookup — retry a few times
     * against the DB and fail hard instead of proceeding with a duplicate.
     *
     * @return string Unique transaction ID.
     */
    protected function generateTransactionId(int $uniqueTail = 0, string $gatewayId = ''): string
    {
        // ponytail: a tail of N digits holds 10^N invoices of one gateway; past ~half of that
        // the five draws start to fail and the gateway needs a longer number of its own.
        for ($attempt = 0; $attempt < ( $uniqueTail > 0 ? 20 : 5 ); $attempt++) {
            $candidate = (string) random_int(100_000_000_000, 999_999_999_999);

            if (PaymentInvoice::findOne(['transactionId' => $candidate]) !== null) {
                continue;
            }

            if ($uniqueTail > 0 && $this->tailTaken($gatewayId, substr($candidate, -$uniqueTail))) {
                continue;
            }

            return $candidate;
        }

        throw new PaymentException('Failed to generate a unique transaction id');
    }

    protected function tailTaken(string $gatewayId, string $tail): bool
    {
        return (
            db()
                ->select('id')
                ->from('payment_invoices')
                ->where('gateway', $gatewayId)
                ->where('transaction_id', 'LIKE', '%' . $tail)
                ->limit(1)
                ->fetchAll() !== []
        );
    }

    /**
     * Balance units an amount of the currency credits, in minor units: rounded here,
     * once — the credit path reads the stored result and never converts again.
     *
     * @throws PaymentException the result is nothing, or more than an amount column holds
     */
    protected function convertAmountToCurrency(int $originalMinor, Currency $currency): int
    {
        try {
            $converted = Minor::convert($originalMinor, $currency->exchange_rate);
        } catch (InvalidArgumentException) {
            throw new PaymentException('Payment amount exceeds maximum limit');
        }

        if ($converted <= 0) {
            throw new PaymentException('Payment amount is too small for this currency');
        }

        if ($converted > self::MAX_AMOUNT_MINOR) {
            throw new PaymentException('Payment amount exceeds maximum limit');
        }

        return $converted;
    }

    /**
     * @param PaymentGateway  $gateway        Payment gateway entity.
     * @param PaymentInvoice  $paymentInvoice Payment invoice entity.
     * @param string          $code           Currency code.
     *
     * @return Currency|null Currency entity or null if not found.
     */
    protected function getCurrency(PaymentGateway $gateway, PaymentInvoice $paymentInvoice, string $code): ?Currency
    {
        $currency = Currency::findOne(['code' => $code]);

        if (empty($currency) || !$currency->hasPayment($gateway)) {
            return null;
        }

        $paymentInvoice->currency = $currency;

        return $currency;
    }
}
