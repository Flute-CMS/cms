<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/** Stands where the database-backed credit and reversal paths are; records what reaches them. */
final class RecordingProcessor extends PaymentProcessor
{
    /** @var list<array{0: string, 1: ?float, 2: ?string, 3: ?string}> */
    public array $credits = [];

    /** @var list<array{0: PaymentReversal, 1: ?string}> */
    public array $reversals = [];

    /** @var list<string> */
    public array $handled = [];

    public ?Throwable $throw = null;

    public bool $reversalApplied = true;

    public function __construct()
    {
        parent::__construct(new GatewayFactory(), new EventDispatcher());
    }

    public function setInvoiceAsPaid(
        string $transactionId,
        ?float $verifyAmount = null,
        ?string $gatewayName = null,
        ?string $paidCurrency = null,
        ?string $paidVia = null,
    ): void {
        $this->credits[] = [$transactionId, $verifyAmount, $gatewayName, $paidCurrency];
        $this->fail();
    }

    public function applyReversal(PaymentReversal $reversal, ?User $actor = null, ?string $expectedGateway = null): bool
    {
        $this->reversals[] = [$reversal, $expectedGateway];
        $this->fail();

        return $this->reversalApplied;
    }

    public function handlePayment(string $gatewayName): void
    {
        $this->handled[] = $gatewayName;
        $this->fail();
    }

    private function fail(): void
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }
    }
}
