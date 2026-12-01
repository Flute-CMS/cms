<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** GatewayIntake with its database and rate-limit seams held in memory. */
final class TestableIntake extends GatewayIntake
{
    public ?PaymentGateway $gateway = null;

    public ?PaymentInvoice $invoice = null;

    /** @var array<string, PaymentInvoice> "<gateway>|<external id>" => invoice */
    public array $byExternalId = [];

    public MemoryJournal $memory;

    public RecordingStates $recorded;

    public bool $limitExceeded = false;

    /** What a look at the bucket says, before anything is taken from it. */
    public bool $limitReached = false;

    /** @var list<string> */
    public array $throttled = [];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    public array $audited = [];

    public function __construct(GatewayRegistry $registry, PaymentProcessor $processor, EventDispatcher $events)
    {
        $this->memory = new MemoryJournal();
        $this->recorded = new RecordingStates();

        parent::__construct($registry, $processor, $events, $this->memory, $this->recorded);
    }

    protected function enabledGateway(string $gatewayId): ?PaymentGateway
    {
        return $this->gateway?->adapter === $gatewayId ? $this->gateway : null;
    }

    protected function findInvoice(string $transactionId): ?PaymentInvoice
    {
        return $this->invoice?->transactionId === $transactionId ? $this->invoice : null;
    }

    /** @return list<string> */
    protected function startedIds(PaymentInvoice $invoice): array
    {
        $earlier = $invoice->getAdditional()[\Flute\Core\Modules\Payments\Services\InvoiceStates::STARTED] ?? [];

        $current = (string) $invoice->externalId;

        return array_values(array_filter([...array_diff((array) $earlier, [$current]), $current]));
    }

    protected function findInvoiceByExternalId(string $gatewayId, string $externalId): ?PaymentInvoice
    {
        return $this->byExternalId[$gatewayId . '|' . $externalId] ?? null;
    }

    protected function invalidLimitExceeded(string $gatewayId, string $ip): bool
    {
        $this->throttled[] = $gatewayId . '@' . $ip;

        return $this->limitExceeded;
    }

    protected function invalidLimitReached(string $gatewayId, string $ip): bool
    {
        return $this->limitReached;
    }

    protected function audit(string $action, string $transactionId, array $payload): void
    {
        $this->audited[] = [$action, $transactionId, $payload];
    }
}
