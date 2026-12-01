<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent;
use Flute\Core\Modules\Payments\Events\PaymentRefundedEvent;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent;
use Flute\Core\Queue\Contracts\JobInterface;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

/**
 * Relay target for transactional-outbox rows.
 *
 * Producers append an outbox row IN THE SAME transaction as the money write, shaped
 * {"queue_job": DispatchDomainEventJob::class, "data": {"event": ..., ...}}; the relay pushes this job after commit,
 * so the event fires at-least-once even if the process dies between commit and dispatch.
 *
 * Re-dispatches under the producer's own event name: existing listeners are subscribed to it.
 * Known event names are rehydrated into their real event class; other names get the generic carrier.
 * Module listeners for their own outbox events must expect that carrier.
 */
class DispatchDomainEventJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $event = (string) ( $payload['event'] ?? '' );

        if ($event === '') {
            return;
        }

        try {
            events()->dispatch($this->rehydrate($event, $payload) ?? new OutboxDomainEvent($event, $payload), $event);
        } catch (Throwable $e) {
            // A listener throwing must not poison the queue job permanently; the
            // outbox row is already marked dispatched, so log and move on.
            logs('queue')->error('DispatchDomainEventJob failed for [' . $event . ']: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rehydrate(string $event, array $payload): ?Event
    {
        return match ($event) {
            PaymentSuccessEvent::NAME => $this->rehydratePaymentSuccess($payload),
            PaymentRefundedEvent::NAME,
            PaymentDisputeOpenedEvent::NAME,
            PaymentDisputeResolvedEvent::NAME,
                => $this->rehydrateReversal($event, $payload),
            PurchaseCompletedEvent::NAME, PurchaseRefundedEvent::NAME => $this->rehydratePurchase($event, $payload),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rehydratePurchase(string $event, array $payload): ?Event
    {
        $user = isset($payload['user_id']) ? $this->findUser((int) $payload['user_id']) : null;
        $purchaseId = (int) ( $payload['purchase_id'] ?? 0 );
        if (!$user instanceof User || $purchaseId <= 0) {
            return null;
        }

        $fields = [
            $user,
            (float) ( $payload['amount'] ?? 0 ),
            (string) ( $payload['source'] ?? '' ),
            (string) ( $payload['reference'] ?? '' ),
            $purchaseId,
            (int) ( $payload['ledger_id'] ?? 0 ),
        ];

        return $event === PurchaseRefundedEvent::NAME
            ? new PurchaseRefundedEvent(...$fields, full: (bool) ( $payload['full'] ?? true ))
            : new PurchaseCompletedEvent(...$fields);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rehydrateReversal(string $event, array $payload): ?Event
    {
        $invoice = isset($payload['invoice_id']) ? $this->findInvoice((int) $payload['invoice_id']) : null;
        $user = isset($payload['user_id']) ? $this->findUser((int) $payload['user_id']) : null;
        $reversalId = (int) ( $payload['reversal_id'] ?? 0 );

        if (!$invoice instanceof PaymentInvoice || !$user instanceof User || $reversalId <= 0) {
            return null;
        }

        return match ($event) {
            PaymentRefundedEvent::NAME => new PaymentRefundedEvent(
                $invoice,
                $user,
                (float) ( $payload['balance_debited'] ?? 0 ),
                (bool) ( $payload['full'] ?? false ),
                $reversalId,
            ),
            PaymentDisputeOpenedEvent::NAME => new PaymentDisputeOpenedEvent($invoice, $user, $reversalId),
            default => new PaymentDisputeResolvedEvent(
                $invoice,
                $user,
                (bool) ( $payload['won'] ?? false ),
                $reversalId,
            ),
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rehydratePaymentSuccess(array $payload): ?PaymentSuccessEvent
    {
        $invoice = isset($payload['invoice_id']) ? $this->findInvoice((int) $payload['invoice_id']) : null;
        $user = isset($payload['user_id']) ? $this->findUser((int) $payload['user_id']) : null;

        return $invoice instanceof PaymentInvoice && $user instanceof User
            ? new PaymentSuccessEvent($invoice, $user)
            : null;
    }

    /** @codeCoverageIgnore Thin ActiveRecord wrappers, overridden by tests to avoid a DB. */
    protected function findInvoice(int $id): ?PaymentInvoice
    {
        return PaymentInvoice::findByPK($id);
    }

    protected function findUser(int $id): ?User
    {
        return User::findByPK($id);
    }
}
