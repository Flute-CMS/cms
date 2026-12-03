<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Processors\GatewayPaymentDataBuilder;
use Flute\Core\Modules\Payments\Recipients\SteamRecipientResolver;
use Flute\Core\Modules\Payments\Review\TransferTails;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\ReversalLedger;
use Flute\Core\Players\SteamId;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/** Starts a payment through a gateway driver; the invoice only learns that it is pending and the gateway's payment id. */
final class GatewayCheckout
{
    private const MAX_PAYER_VALUE = 255;

    /** The currency a gateway is told for an invoice without one. */
    public const FALLBACK_CURRENCY = 'RUB';

    /** The setting the admin adds for a driver with a widget: `page` (default) or `widget`. */
    public const MODE = 'checkoutMode';
    public const MODE_WIDGET = 'widget';

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly GatewayPaymentDataBuilder $amounts,
        private readonly InvoiceStates $states,
        private readonly TransferTails $tails = new TransferTails(),
    ) {
    }

    /** @return list<Field> what the payer must fill in before the payment can start */
    public function payerFields(string $gatewayId): array
    {
        return $this->registry->definition($gatewayId)->payerFields ?? [];
    }

    /**
     * What the account already says for the payer fields that ask for it: the payer's linked
     * Steam, else the SteamID a guest named as the recipient.
     *
     * @return array<string, string>
     */
    public function prefilled(PaymentInvoice $invoice, string $gatewayId): array
    {
        $values = [];

        foreach ($this->payerFields($gatewayId) as $field) {
            if ($field->prefill !== Field::STEAM_ID) {
                continue;
            }

            $source = (string) $invoice->recipientSource;
            $link = $invoice->payer?->getSocialNetwork('Steam');
            $steam = $link !== null ? $link->value : ( str_starts_with($source, 'steam:') ? substr($source, 6) : null );
            $steam = $steam !== null ? SteamId::toSteam64((string) $steam) : null;

            if ($steam !== null) {
                $values[$field->key] = $steam;
            }
        }

        return $values;
    }

    /**
     * Whether the payment page must ask: a required payer field the account left empty.
     *
     * @param array<string, string> $prefilled
     */
    public function mustAsk(string $gatewayId, array $prefilled): bool
    {
        foreach ($this->payerFields($gatewayId) as $field) {
            if ($field->required && !isset($prefilled[$field->key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $input untrusted form input
     *
     * @return array{values: array<string, string>, errors: array<string, string>} errors: field key => i18n key
     */
    public function validatePayer(string $gatewayId, array $input): array
    {
        $values = [];
        $errors = [];

        foreach ($this->payerFields($gatewayId) as $field) {
            $raw = $input[$field->key] ?? '';
            $value = is_scalar($raw) ? trim((string) $raw) : '';

            if ($value === '') {
                if ($field->required) {
                    $errors[$field->key] = 'lk.pay.field_required';
                }

                continue;
            }

            if ($field->prefill === Field::STEAM_ID) {
                $value = ( new SteamRecipientResolver() )->normalize($value) ?? '';
            }

            $valid =
                $value !== ''
                && mb_strlen($value) <= self::MAX_PAYER_VALUE
                && match ($field->type) {
                    Field::NUMBER => is_numeric($value),
                    Field::SELECT => array_key_exists($value, $field->options),
                    Field::TOGGLE => in_array($value, ['0', '1'], true),
                    default => true,
                }
                && (
                    $field->rules === []
                    || validator()->validate([$field->key => $value], [$field->key => $field->rules])
                );

            if ($valid) {
                $values[$field->key] = $value;
            } else {
                $errors[$field->key] = 'lk.pay.field_invalid';
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /** The method saved at purchase, if it is still on: a stale one leaves the choice to the gateway. */
    private static function method(
        PaymentInvoice $invoice,
        PaymentGatewayEntity $gateway,
        string $currency,
        float|int|string $base,
    ): ?string {
        $id = $invoice->getAdditional()['method'] ?? null;
        $method = is_string($id) ? PaymentMethods::allowed($gateway, $id, $currency, $base) : null;

        return $method instanceof PaymentMethod ? $method->id : null;
    }

    /** The invoice as its gateway knows it: what polling and a refund from the site hand to the driver. */
    public function reference(PaymentInvoice $invoice, PaymentGatewayEntity $gateway): InvoiceRef
    {
        $base = $invoice->currency !== null ? $invoice->originalAmount : $invoice->amount;

        return new InvoiceRef(
            (string) $invoice->transactionId,
            $invoice->externalId,
            $invoice->isPaid
                ? ReversalLedger::paidMoney($invoice)
                : $this->amounts->gatewayMoney(
                    $base,
                    PaymentMethods::invoiceFee($invoice, $gateway),
                    strtoupper(trim((string) ( $invoice->currency->code ?? self::FALLBACK_CURRENCY ))),
                ),
            (bool) $invoice->isPaid,
            DateTimeImmutable::createFromInterface($invoice->createdAt),
        );
    }

    /** The owner chose the widget window for a gateway whose driver has a widget. */
    public function opensWidget(PaymentGatewayEntity $gateway): bool
    {
        try {
            return (
                ( $this->registry->definition($gateway->adapter)->widget ?? false )
                && $this->registry->context($gateway)->settings->string(self::MODE) === self::MODE_WIDGET
            );
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, string> $payer values accepted by {@see validatePayer()}
     * @param bool $widget the payer is in our widget frame; honoured only when {@see opensWidget()}
     *
     * @throws GatewayException a refusal the payer may read
     * @throws PaymentException the gateway cannot take this invoice
     */
    public function start(
        PaymentInvoice $invoice,
        PaymentGatewayEntity $gateway,
        array $payer = [],
        bool $widget = false,
    ): Checkout {
        $driver = $this->registry->native($gateway->adapter);

        if ($driver === null || !$gateway->enabled || $invoice->gateway !== $gateway->adapter || $invoice->isPaid) {
            throw new PaymentException('Gateway is not available for this invoice');
        }

        if (InvoiceStates::lapsed($invoice)) {
            throw new PaymentException(__('lk.pay.invoice_expired'));
        }

        $base = $invoice->currency !== null ? $invoice->originalAmount : $invoice->amount;
        $currency = strtoupper(trim((string) ( $invoice->currency->code ?? self::FALLBACK_CURRENCY )));

        // Gateways speak ISO 4217; a site currency like USDT cannot be told to one.
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || !$driver->definition()->supportsCurrency($currency)) {
            throw new PaymentException(__('lk.pay.currency_unsupported', [':code' => $currency]));
        }

        $context = $this->registry->context($gateway);

        $checkout = $driver->start(
            new PaymentRequest(
                (string) $invoice->transactionId,
                $this->amounts->gatewayMoney($base, PaymentMethods::invoiceFee($invoice, $gateway), $currency),
                __('lk.pay.description', [':id' => (string) $invoice->transactionId]),
                (string) app()->getLang(),
                $invoice->payer?->email,
                (string) request()->ip(),
                $payer,
                $invoice->payer !== null,
                self::method($invoice, $gateway, $currency, $base),
                $widget && $this->opensWidget($gateway),
            ),
            $context,
        );

        if ($checkout->review !== null) {
            // The details hold from the invoice's birth, not from this page load.
            $deadline = ElapsedTime::shift($invoice->createdAt, max(1, $checkout->review->payMinutes) * 60);
            if ($deadline <= new DateTimeImmutable()) {
                throw new PaymentException(__('lk.transfer.expired'));
            }
            $review = $checkout->review;
            $review = $review->withDue(
                $review->tail ? $this->tails->reserve($invoice, $review->amount) : $review->amount,
            );
            $checkout = $checkout
                ->until($deadline)
                ->review($review)
                ->firstLine(['label' => __('lk.transfer.due'), 'value' => $review->dueText(), 'copy' => true]);
            $this->states->deadline($invoice->id, $deadline);
        }

        // Payment details must not travel in the clear; a sandbox may live on http.
        if (
            !$context->testMode
            && $checkout->url !== null
            && strtolower((string) parse_url($checkout->url, PHP_URL_SCHEME)) !== 'https'
        ) {
            logs()->error('payments.checkout.insecure_url', ['gateway' => $gateway->adapter]);

            throw new PaymentException(__('lk.pay.unavailable'));
        }

        try {
            $this->states->pending($invoice->id, $checkout->externalId);
        } catch (Throwable $e) {
            // The payment already exists at the gateway: the payer must still reach it.
            logs()->error('payments.checkout.state_failed', [
                'transaction_id' => (string) $invoice->transactionId,
                'error' => $e::class,
            ]);
        }

        return $checkout;
    }
}
