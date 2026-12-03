<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Closure;
use DateTimeImmutable;

/**
 * What an answering gateway (AnswersGatewayCalls) may use per request; money moves only through apply(), like a notification.
 */
final class GatewayDesk
{
    private bool $refused = false;

    private bool $applied = false;

    /**
     * @param Closure(string): ?InvoiceRef $invoices
     * @param Closure(GatewayEvent): WebhookOutcome $apply
     */
    public function __construct(
        private readonly string $gatewayId,
        private readonly Closure $invoices,
        private readonly Closure $apply,
        private readonly GatewayTransactions $transactions,
    ) {
    }

    /** An unpaid or paid invoice of this gateway by our transaction id; null for any other. */
    public function invoice(string $transactionId): ?InvoiceRef
    {
        return $transactionId !== '' ? ( $this->invoices )($transactionId) : null;
    }

    public function apply(GatewayEvent $event): WebhookOutcome
    {
        $this->applied = true;

        return ( $this->apply )($event);
    }

    /**
     * The request did not prove itself (credentials, signature, address): it is counted
     * against the invalid-attempt limit and journaled as rejected, whatever the driver answers.
     */
    public function refuse(): void
    {
        $this->refused = true;
    }

    public function find(string $externalId): ?GatewayTransaction
    {
        return $this->transactions->find($this->gatewayId, $externalId);
    }

    /** @return list<GatewayTransaction> */
    public function transactionsOf(string $transactionId): array
    {
        return $this->transactions->ofInvoice($this->gatewayId, $transactionId);
    }

    /** @return list<GatewayTransaction> */
    public function transactionsBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->transactions->between($this->gatewayId, $from, $to);
    }

    /** @param array<string, scalar|null> $data */
    public function remember(string $externalId, string $transactionId, string $state, array $data): GatewayTransaction
    {
        return $this->transactions->record($this->gatewayId, $externalId, $transactionId, $state, $data);
    }

    public function refused(): bool
    {
        return $this->refused;
    }

    public function applied(): bool
    {
        return $this->applied;
    }
}
