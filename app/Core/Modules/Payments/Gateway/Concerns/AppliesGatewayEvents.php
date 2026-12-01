<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway\Concerns;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayEventType;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * What GatewayIntake does with a verified event. The database seams (protected methods) are what the unit tests replace.
 */
trait AppliesGatewayEvents
{
    /**
     * @param array<string, string> $http
     */
    private function applyOnce(GatewayEvent $event, string $gatewayId, string $origin, array $http): WebhookOutcome
    {
        try {
            $claim = $this->journal->capture($gatewayId, $event, $origin, $http);
        } catch (Throwable $e) {
            logs()->error('payments.intake.journal_unavailable', ['gateway' => $gatewayId, 'error' => $e::class]);

            return new WebhookOutcome(OutcomeStatus::Retry, $event, 'journal_unavailable');
        }

        if ($claim['processed']) {
            return new WebhookOutcome(OutcomeStatus::Duplicate, $event, 'event_processed');
        }

        $outcome = $this->applyEvent($event, $gatewayId, $origin, $claim['id']);
        $this->journal->finish($claim['id'], $outcome);

        return $outcome;
    }

    private function applyEvent(GatewayEvent $event, string $gatewayId, string $origin, int $claimId): WebhookOutcome
    {
        try {
            $invoice = $this->invoiceOf($event, $gatewayId);
            $transactionId = $event->transactionId ?? $invoice?->transactionId;

            if ($transactionId === null) {
                return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'invoice_not_found');
            }

            if (!$this->startedSo($invoice, $event, $gatewayId)) {
                return $this->unbound($event, $invoice, $gatewayId, $origin);
            }

            if (self::inAnotherCurrency($invoice, $event->amount)) {
                return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'currency_mismatch');
            }

            if ($this->currencyUnstated($invoice, $event->amount, $gatewayId)) {
                return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'currency_unstated');
            }

            if ($invoice instanceof PaymentInvoice && $invoice->gateway === $gatewayId) {
                $this->learnExternalId($invoice, $event);
            }

            return match ($event->type) {
                GatewayEventType::Paid => $this->pay($event, $transactionId, $gatewayId),
                GatewayEventType::Pending => $this->pending($event, $invoice, $gatewayId),
                GatewayEventType::Failed => $this->fail($event, $invoice, $gatewayId, $claimId),
                // A reversal of what was never credited has nothing to undo; answer it like any irrelevant event.
                default => $invoice instanceof PaymentInvoice && $invoice->gateway === $gatewayId && !$invoice->isPaid
                    ? new WebhookOutcome(OutcomeStatus::Ignored, $event, 'not_paid')
                    : $this->reverse($event, $transactionId, $gatewayId),
            };
        } catch (InvoiceAlreadyPaidException) {
            return new WebhookOutcome(OutcomeStatus::Duplicate, $event, 'already_paid');
        } catch (RetryLater $e) {
            return $this->retry($event, $gatewayId, $origin, $e);
        } catch (PaymentException $e) {
            logs()->warning('payments.intake.refused', [
                'gateway' => $gatewayId,
                'origin' => $origin,
                'type' => $event->type->value,
                'transaction_id' => $event->transactionId,
                'error' => $e->getMessage(),
            ]);

            return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'refused');
        } catch (Throwable $e) {
            return $this->retry($event, $gatewayId, $origin, $e);
        }
    }

    private function retry(GatewayEvent $event, string $gatewayId, string $origin, Throwable $e): WebhookOutcome
    {
        logs()->error('payments.intake.failed', [
            'gateway' => $gatewayId,
            'origin' => $origin,
            'type' => $event->type->value,
            'transaction_id' => $event->transactionId,
            'error' => $e->getMessage(),
        ]);

        return new WebhookOutcome(OutcomeStatus::Retry, $event, 'internal_error');
    }

    private function invoiceOf(GatewayEvent $event, string $gatewayId): ?PaymentInvoice
    {
        return $event->transactionId !== null
            ? $this->findInvoice($event->transactionId)
            : $this->findInvoiceByExternalId($gatewayId, (string) $event->externalId);
    }

    /**
     * A shared signing key (one bank key for every merchant) signs other merchants' payments that name our number
     * too: the event must name the gateway payment this invoice was started with.
     */
    private function startedSo(?PaymentInvoice $invoice, GatewayEvent $event, string $gatewayId): bool
    {
        if (!$invoice instanceof PaymentInvoice || $invoice->gateway !== $gatewayId) {
            return true;
        }

        $started = $this->startedIds($invoice);
        $named = array_filter([self::stored($event->startId), self::stored($event->externalId)]);

        // Bound by the driver: a start id it could not name, or one this invoice was not started under, is refused.
        if ($event->bound) {
            return array_intersect($named, $started) !== [];
        }

        return (
            $started === []
            || $event->externalId === null
            || in_array(self::stored($event->externalId), $started, true)
            || ( $this->registry->definition($gatewayId)->paymentIdChanges ?? false )
        );
    }

    /**
     * Every gateway payment the invoice was started under, the current one last; read past the entity, start
     * writes them past it.
     *
     * @return list<string>
     */
    protected function startedIds(PaymentInvoice $invoice): array
    {
        $row = db()
            ->select('external_id', 'additional')
            ->from('payment_invoices')
            ->where('id', $invoice->id)
            ->run()
            ->fetch();
        if (!is_array($row)) {
            return [];
        }
        $additional = json_decode((string) ( $row['additional'] ?? '' ), true);
        $earlier = is_array($additional) && is_array($additional[InvoiceStates::STARTED] ?? null)
            ? array_map(strval(...), $additional[InvoiceStates::STARTED])
            : [];

        $current = (string) ( $row['external_id'] ?? '' );

        return array_values(array_filter([...array_diff($earlier, [$current]), $current]));
    }

    private static function stored(?string $externalId): ?string
    {
        return $externalId === null ? null : mb_strcut($externalId, 0, 128, 'UTF-8');
    }

    private function unbound(
        GatewayEvent $event,
        ?PaymentInvoice $invoice,
        string $gatewayId,
        string $origin,
    ): WebhookOutcome {
        logs()->warning('payments.intake.external_id_mismatch', [
            'gateway' => $gatewayId,
            'origin' => $origin,
            'type' => $event->type->value,
            'transaction_id' => $invoice?->transactionId,
            'invoice_external_id' => $invoice?->externalId,
            'event_external_id' => $event->externalId,
            'event_start_id' => $event->startId,
        ]);

        return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'external_id_mismatch');
    }

    /** Later events may name only the gateway's id. */
    private function learnExternalId(PaymentInvoice $invoice, GatewayEvent $event): void
    {
        $started = $this->startedIds($invoice);
        if ($event->externalId !== null && end($started) !== self::stored($event->externalId)) {
            $this->states->externalId($invoice->id, $event->externalId);
        }
    }

    /**
     * A bare number is the invoice currency only for a gateway that takes nothing else; from a gateway of several
     * currencies it would credit 100 of one as 100 of another.
     */
    private function currencyUnstated(?PaymentInvoice $invoice, Money|string|null $amount, string $gatewayId): bool
    {
        if (!is_string($amount) || !$invoice instanceof PaymentInvoice || $invoice->currency === null) {
            return false;
        }

        $definition = $this->registry->definition($gatewayId);

        return (
            $definition === null
            || !$definition->startCurrency
            && $definition->currencies !== [strtoupper(trim((string) $invoice->currency->code))]
        );
    }

    protected function findInvoice(string $transactionId): ?PaymentInvoice
    {
        return PaymentInvoice::findOne(['transactionId' => $transactionId]);
    }

    /** Only inside the gateway that verified the event; an id two invoices share names neither. */
    protected function findInvoiceByExternalId(string $gatewayId, string $externalId): ?PaymentInvoice
    {
        $found = PaymentInvoice::query()
            ->where(['gateway' => $gatewayId, 'externalId' => $externalId])
            ->limit(2)
            ->fetchAll();

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * An invoice without a currency was sent in the fallback currency, the only one its money may come back in.
     */
    private static function inAnotherCurrency(?PaymentInvoice $invoice, Money|string|null $amount): bool
    {
        return (
            $amount instanceof Money
            && $invoice instanceof PaymentInvoice
            && $invoice->currency === null
            && $amount->currency !== GatewayCheckout::FALLBACK_CURRENCY
        );
    }

    /** @param array<string, mixed> $payload */
    protected function audit(string $action, string $transactionId, array $payload): void
    {
        app(AuditLogService::class)->record($action, 'payment.invoice', $transactionId, $payload);
    }

    /** @throws PaymentException */
    private function pay(GatewayEvent $event, string $transactionId, string $gatewayId): WebhookOutcome
    {
        $amount = $event->amount;

        if ($amount === null) {
            return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'amount_missing');
        }

        // A bare string is in the invoice currency; a Money carries its own, which the credit path compares.
        [$paid, $currency] = $amount instanceof Money
            ? [(float) $amount->decimal(), $amount->currency]
            : [(float) str_replace(',', '.', $amount), null];

        $this->processor->setInvoiceAsPaid($transactionId, $paid, $gatewayId, $currency, $event->method);

        return new WebhookOutcome(OutcomeStatus::Accepted, $event);
    }

    private function pending(GatewayEvent $event, ?PaymentInvoice $invoice, string $gatewayId): WebhookOutcome
    {
        if ($invoice instanceof PaymentInvoice && $invoice->gateway === $gatewayId && !$invoice->isPaid) {
            $this->states->pending($invoice->id);
        }

        return new WebhookOutcome(OutcomeStatus::Ignored, $event, 'pending');
    }

    private function fail(
        GatewayEvent $event,
        ?PaymentInvoice $invoice,
        string $gatewayId,
        int $claimId,
    ): WebhookOutcome {
        if (!$invoice instanceof PaymentInvoice || $invoice->gateway !== $gatewayId || $invoice->isPaid) {
            return new WebhookOutcome(OutcomeStatus::Ignored, $event, 'failed_unmatched');
        }

        $this->states->failed($invoice->id);

        // Two deliveries of one event can both get here; only the one that closes
        // the journal row announces the failure.
        if (!$this->journal->settle($claimId, 'failed')) {
            return new WebhookOutcome(OutcomeStatus::Ignored, $event, 'failed');
        }

        try {
            $this->events->dispatch(new PaymentFailedEvent(null, $invoice, $event->reason), PaymentFailedEvent::NAME);
        } catch (Throwable $e) {
            logs()->error('PaymentFailedEvent listener failed: ' . $e->getMessage());
        }

        $this->audit('payment.invoice.failed', (string) $invoice->transactionId, [
            'gateway' => $gatewayId,
            'message' => $event->reason,
            'successful' => false,
        ]);

        return new WebhookOutcome(OutcomeStatus::Ignored, $event, 'failed');
    }

    /** @throws PaymentException */
    private function reverse(GatewayEvent $event, string $transactionId, string $gatewayId): WebhookOutcome
    {
        $type = PaymentReversalType::from($event->type->value);
        $amount = $event->amount;

        if (is_string($amount) || $event->eventId === null) {
            return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'malformed_reversal');
        }

        $minor = $amount?->minor;

        if ($event->cumulative ? $minor === null : $minor !== null && $minor <= 0) {
            return new WebhookOutcome(OutcomeStatus::Rejected, $event, 'malformed_reversal');
        }

        // A running total of zero is «nothing refunded yet».
        if ($event->cumulative && $minor <= 0) {
            return new WebhookOutcome(OutcomeStatus::Duplicate, $event);
        }

        $applied = $this->processor->applyReversal(
            new PaymentReversal(
                $type,
                $transactionId,
                $event->eventId,
                $minor,
                $amount?->currency,
                $event->reason,
                cumulative: $event->cumulative,
                places: $amount !== null ? Money::places($amount->currency) : null,
            ),
            null,
            $gatewayId,
        );

        return new WebhookOutcome($applied ? OutcomeStatus::Accepted : OutcomeStatus::Duplicate, $event);
    }
}
