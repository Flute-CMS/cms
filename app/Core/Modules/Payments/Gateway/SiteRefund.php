<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Contracts\InitiatesRefunds;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Services\FileLockService;

/**
 * A refund started from the site: the gateway's answer is applied like its own refund notification, through the same intake and guards.
 */
final class SiteRefund
{
    private const NONCE_TTL = 86400;

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly GatewayIntake $intake,
        private readonly GatewayCheckout $checkout,
    ) {
    }

    public function supports(PaymentInvoice $invoice): bool
    {
        // The driver alone is not enough: refund() needs the keys of a connected gateway.
        return (
            $invoice->isPaid
            && $this->registry->native((string) $invoice->gateway) instanceof InitiatesRefunds
            && PaymentGatewayEntity::findOne(['adapter' => (string) $invoice->gateway]) !== null
        );
    }

    /**
     * @param string $amount major units of the invoice currency
     * @param string $nonce identifies one submitted form: the same nonce never reaches the gateway twice
     *
     * @throws GatewayException the gateway refused or did not answer — nothing changed on our side
     * @throws PaymentException the invoice cannot be refunded this way
     */
    public function refund(PaymentInvoice $invoice, string $amount, string $reason, string $nonce): WebhookOutcome
    {
        $gatewayId = (string) $invoice->gateway;
        $driver = $this->registry->native($gatewayId);
        $gateway = PaymentGatewayEntity::findOne(['adapter' => $gatewayId]);

        if (!$driver instanceof InitiatesRefunds || !$gateway instanceof PaymentGatewayEntity || !$invoice->isPaid) {
            throw new PaymentException('The gateway cannot refund this invoice');
        }

        $reference = $this->checkout->reference($invoice, $gateway);

        // One refund of an invoice at a time: the second click waits and then meets the nonce.
        $lock = FileLockService::acquireLockWithWait(storage_path(
            'app/locks/payment-refund-' . $invoice->id . '.lock',
        ));
        if ($lock === false) {
            throw new PaymentException('Another refund of this invoice is in progress');
        }

        try {
            // ponytail: the nonce lives in the cache; with a per-request cache driver a
            // repeat reaches the gateway, where only the driver's idempotency key stops it.
            $seen = 'payments.site_refund.' . sha1($invoice->id . ':' . $nonce);
            if (cache()->get($seen) !== null) {
                return new WebhookOutcome(OutcomeStatus::Duplicate, null, 'form_resubmitted');
            }

            $event = $driver->refund(
                $reference,
                Money::ofMajor($amount, $reference->amount->currency),
                $reason,
                $this->registry->context($gateway),
            );

            // From here the money is on its way back: whatever happens next, do not ask again.
            cache()->set($seen, 1, self::NONCE_TTL);

            if (
                $event->type !== GatewayEventType::Refund
                || ( $event->transactionId ?? (string) $invoice->transactionId ) !== (string) $invoice->transactionId
            ) {
                logs()->error('payments.site_refund.foreign_event', [
                    'gateway' => $gatewayId,
                    'type' => $event->type->value,
                ]);

                return new WebhookOutcome(OutcomeStatus::Retry, null, 'foreign_event');
            }

            return $this->intake->apply($event, $gatewayId, 'refund');
        } finally {
            FileLockService::releaseLock($lock);
        }
    }
}
