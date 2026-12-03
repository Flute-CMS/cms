<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Contracts\HandlesPaymentReversals;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Enums\PromoType;
use Flute\Core\Modules\Payments\Events\AfterGatewayResponseEvent;
use Flute\Core\Modules\Payments\Events\BeforeGatewayProcessingEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\PaymentUrls;
use Flute\Core\Modules\Payments\Processors\Concerns\CompletesGatewayPayments;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\RefundService;
use Flute\Core\Services\AuditLogService;
use Omnipay\Common\GatewayInterface;
use Omnipay\Common\Message\RedirectResponseInterface;
use Omnipay\Common\Message\ResponseInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentProcessor
{
    use CompletesGatewayPayments;

    protected GatewayFactory $gatewayFactory;

    protected EventDispatcher $dispatcher;

    protected GatewayCompletionResolver $completionResolver;

    protected AmountVerifier $amountVerifier;

    protected NotificationPayloadNormalizer $payloadNormalizer;

    protected InvoiceCreator $invoiceCreator;

    protected PaymentCreditor $paymentCreditor;

    protected GatewayPaymentDataBuilder $paymentDataBuilder;

    protected RedirectResponder $redirectResponder;

    /**
     * Collaborators default to their own construction, so two-argument call sites keep working and tests can inject doubles.
     *
     * @param GatewayFactory   $gatewayFactory  Factory to create payment gateways.
     * @param EventDispatcher  $eventDispatcher Event dispatcher for handling events.
     */
    public function __construct(
        GatewayFactory $gatewayFactory,
        EventDispatcher $eventDispatcher,
        ?GatewayCompletionResolver $completionResolver = null,
        ?AmountVerifier $amountVerifier = null,
        ?NotificationPayloadNormalizer $payloadNormalizer = null,
        ?InvoiceCreator $invoiceCreator = null,
        ?PaymentCreditor $paymentCreditor = null,
        ?GatewayPaymentDataBuilder $paymentDataBuilder = null,
        ?RedirectResponder $redirectResponder = null,
    ) {
        $this->gatewayFactory = $gatewayFactory;
        $this->dispatcher = $eventDispatcher;
        $this->completionResolver = $completionResolver ?? new GatewayCompletionResolver();
        $this->amountVerifier = $amountVerifier ?? new AmountVerifier();
        $this->payloadNormalizer = $payloadNormalizer ?? new NotificationPayloadNormalizer();
        $this->invoiceCreator = $invoiceCreator ?? new InvoiceCreator($eventDispatcher);
        $this->paymentCreditor = $paymentCreditor ?? new PaymentCreditor($eventDispatcher, $this->amountVerifier);
        $this->paymentDataBuilder = $paymentDataBuilder ?? new GatewayPaymentDataBuilder();
        $this->redirectResponder = $redirectResponder ?? new RedirectResponder();
    }

    /**
     * @param string      $gatewayName  Name of the payment gateway.
     * @param int|float   $amount       Amount to be paid.
     * @param string|null $promo        Promo code, if any.
     * @param string|null $currencyCode Currency code, if any.
     *
     * @throws PaymentException
     * @return PaymentInvoice The created invoice.
     */
    public function createInvoice(
        string $gatewayName,
        $amount,
        ?string $promo = null,
        ?string $currencyCode = null,
        ?\Flute\Core\Database\Entities\User $recipient = null,
        ?string $recipientSource = null,
        ?string $method = null,
    ): PaymentInvoice {
        return $this->invoiceCreator->create(
            $gatewayName,
            $amount,
            $promo,
            $currencyCode,
            $recipient,
            $recipientSource,
            $method,
        );
    }

    /**
     * @param string $gatewayName Name of the gateway.
     *
     * @throws PaymentException
     */
    public function handlePayment(string $gatewayName): void
    {
        if (!payments()->gatewayExists($gatewayName)) {
            throw new PaymentException('Gateway does not exist');
        }

        $gatewayEntity = PaymentGateway::findOne(['enabled' => true, 'adapter' => $gatewayName]);

        if (!$gatewayEntity) {
            throw new PaymentException("Gateway wasn't found");
        }

        logs()->debug('payments.processor.handle.start', [
            'gateway' => $gatewayName,
            'keys' => array_keys((array) request()->input()),
        ]);

        $gateway = $this->initializedGateway(
            $this->gatewayFactory->create($gatewayEntity),
            "Gateway {$gatewayName} could not be initialized",
            'completePurchase',
        );

        $response = $this->completePayment($gateway, request()->input());

        // The notification is verified at this point (driver response). A driver that
        // reports refunds/disputes turns it into a reversal; otherwise it is a payment.
        $reversal = $this->reversalFrom($gatewayName, $response);
        if ($reversal !== null) {
            $applied = $this->applyReversal($reversal, null, $gatewayName);
            logs()->info('payments.webhook.reversal', [
                'gateway' => $gatewayName,
                'type' => $reversal->type->value,
                'applied' => $applied,
            ]);

            return;
        }

        if ($response->isSuccessful()) {
            $this->processSuccessfulPayment($response, $gatewayName);
            logs()->info('payments.processor.handle.success', [
                'gateway' => $gatewayName,
            ]);
        } else {
            $this->processFailedPayment($response);
        }
    }

    /**
     * @throws PaymentException
     */
    public function setInvoiceAsPaid(
        string $transactionId,
        ?float $verifyAmount = null,
        ?string $gatewayName = null,
        ?string $paidCurrency = null,
        ?string $paidVia = null,
    ): void {
        $this->paymentCreditor->credit(
            $transactionId,
            $verifyAmount,
            fn(array $promoData, $amount): float => $this->calculatePromoBonus($promoData, $amount),
            false,
            $gatewayName,
            $paidCurrency,
            paidVia: $paidVia,
        );
    }

    /**
     * Admin-confirmed manual credit: skips gateway amount verification; an open-amount invoice needs the amount received.
     *
     * @throws PaymentException
     */
    public function setInvoiceAsPaidManually(string $transactionId, ?string $amount = null): void
    {
        $this->paymentCreditor->credit(
            $transactionId,
            null,
            fn(array $promoData, $amount): float => $this->calculatePromoBonus($promoData, $amount),
            true,
            manualAmount: $amount,
        );
    }

    /**
     * Apply a verified refund or dispute event (webhook path, PSP polling, admin); idempotent per invoice and gateway event id.
     *
     * @param ?string $expectedGateway when set, the invoice must belong to this adapter
     *
     * @throws PaymentException unknown/unpaid invoice, wrong gateway/currency, over-refund
     *
     * @return bool false when the event was already applied
     */
    public function applyReversal(PaymentReversal $reversal, ?User $actor = null, ?string $expectedGateway = null): bool
    {
        return $reversal->type === PaymentReversalType::Refund
            ? app(RefundService::class)->refund($reversal, $actor, $expectedGateway)
            : app(ChargebackService::class)->handleDispute($reversal, $actor, $expectedGateway);
    }

    /**
     * Final chargeback shortcut (= dispute lost without a PSP event id), for the admin action.
     *
     * @throws PaymentException unknown or unpaid invoice
     */
    public function markChargeback(
        string $transactionId,
        string $reason = '',
        ?User $actor = null,
    ): PaymentChargeback {
        return app(ChargebackService::class)->markChargeback($transactionId, $reason, $actor);
    }

    /**
     * @param array $promoData Promo data array.
     * @param float $amount    Original amount.
     *
     * @return float Calculated promo bonus.
     */
    public function calculatePromoBonus(array $promoData, $amount): float
    {
        return PromoType::bonusOf($promoData, $amount);
    }

    /**
     * @param PaymentInvoice  $invoice       Payment invoice entity.
     * @param PaymentGateway  $gatewayEntity Payment gateway entity.
     *
     * @throws PaymentException
     */
    public function processPayment(PaymentInvoice $invoice, PaymentGateway $gatewayEntity): Response
    {
        if (InvoiceStates::lapsed($invoice)) {
            throw new PaymentException(__('lk.pay.invoice_expired'));
        }

        $additional = $this->decodeAdditional($gatewayEntity->additional);

        $gateway = $this->initializedGateway(
            $this->gatewayFactory->create($gatewayEntity),
            'Gateway could not be initialized',
            'purchase',
        );

        $baseAmount = $invoice->currency ? $invoice->originalAmount : $invoice->amount;
        $gatewayAmount = $this->paymentDataBuilder->computeGatewayAmount($baseAmount, $gatewayEntity->fee);

        $additional = $this->paymentDataBuilder->applyPlaceholders(
            $additional,
            $gatewayAmount,
            (string) $invoice->transactionId,
            $invoice->currency->code ?? '',
        );

        $paymentData = array_merge([
            'amount' => $gatewayAmount,
            'transactionId' => (string) $invoice->transactionId,
            'cancelUrl' => url('/lk/fail')->get(),
            'returnUrl' => url('/lk/success')->get(),
        ], $additional);

        if (!isset($paymentData['currency'])) {
            $paymentData['currency'] = $invoice->currency->code ?? 'RUB';
        }

        if (method_exists($gateway, 'getTestMode')) {
            $paymentData['testMode'] = $gateway->getTestMode();
        }

        $paymentData = $this->paymentDataBuilder->flattenKeys($paymentData);

        $event = $this->dispatcher->dispatch(
            new BeforeGatewayProcessingEvent($invoice, $gatewayEntity, $gateway, $paymentData),
            BeforeGatewayProcessingEvent::NAME,
        );

        $paymentData = $event->getPaymentData();
        $gatewayEntity = $event->getPaymentGateway();
        $invoice = $event->getInvoice();

        if (!$gatewayEntity instanceof PaymentGateway) {
            throw new PaymentException('Gateway event returned invalid payment gateway');
        }

        $paymentData['notifyUrl'] = PaymentUrls::webhookFor($gatewayEntity->adapter, legacy: true);

        $response = $gateway->purchase($paymentData)->send();
        if (!$response instanceof ResponseInterface) {
            throw new PaymentException('Gateway returned invalid payment response');
        }

        $this->dispatcher->dispatch(
            new AfterGatewayResponseEvent($invoice, $response),
            AfterGatewayResponseEvent::NAME,
        );

        if ($response->isRedirect() && $response instanceof RedirectResponseInterface) {
            // Some gateways need a POST-redirect form, not a plain 302; the responder picks the right one.
            return $this->redirectResponder->respond($response);
        }

        throw new PaymentException($response->getMessage() ?? $response->getData()['message'] ?? 'Unknown error');
    }

    private function reversalFrom(string $gatewayName, ResponseInterface $verified): ?PaymentReversal
    {
        $drivers = app(PaymentDriverFactory::class);

        foreach (array_keys($drivers->getDrivers()) as $key) {
            $driver = $drivers->make((string) $key);
            if ($driver->getAdapter() === $gatewayName && $driver instanceof HandlesPaymentReversals) {
                return $driver->parseReversal(request(), $verified);
            }
        }

        return null;
    }

    /**
     * @throws PaymentException
     */
    private function initializedGateway(
        ?GatewayInterface $gateway,
        string $message,
        string $requiredMethod,
    ): GatewayInterface {
        if ($gateway === null || !method_exists($gateway, $requiredMethod)) {
            throw new PaymentException($message);
        }

        return $gateway;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function auditPaymentEvent(string $action, ?string $transactionId, array $payload): void
    {
        /** @var AuditLogService $audit */
        $audit = app(AuditLogService::class);
        $audit->record($action, 'payment.invoice', $transactionId, $payload);
    }

    /**
     * Decode gateway additional config, handling both plaintext JSON and encrypted strings.
     */
    private function decodeAdditional(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        try {
            $json = encrypt()->decryptString($raw);
            $decoded = json_decode($json, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        } catch (\Throwable $e) {
            logs()->warning('payments.decode_additional_failed', [
                'error' => $e->getMessage(),
            ]);
        }

        return [];
    }
}
