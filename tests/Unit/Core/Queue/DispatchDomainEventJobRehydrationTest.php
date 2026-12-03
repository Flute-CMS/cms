<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent;
use Flute\Core\Modules\Payments\Events\PaymentRefundedEvent;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\Jobs\OutboxDomainEvent;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Queue\Fixtures\FakeDomainEventDispatcher;

/**
 * Listeners are typed for the original event class, so a known event is rehydrated, not sent as OutboxDomainEvent.
 */
final class DispatchDomainEventJobRehydrationTest extends FluteTestCase
{
    protected function setUp(): void
    {
        FakeDomainEventDispatcher::$dispatched = null;
    }

    public function test_known_event_is_rehydrated_into_its_real_type(): void
    {
        $job = $this->jobWith(invoice: new PaymentInvoice(), user: new User());

        $job->handle([
            'event' => PaymentSuccessEvent::NAME,
            'invoice_id' => 7,
            'user_id' => 3,
            'amount' => 10.0,
        ]);

        self::assertInstanceOf(PaymentSuccessEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    public function test_unknown_event_falls_back_to_the_generic_carrier(): void
    {
        $job = $this->jobWith(invoice: null, user: null);

        $job->handle(['event' => 'balance.admin_adjusted', 'user_id' => 3]);

        self::assertInstanceOf(OutboxDomainEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    public function test_known_event_falls_back_to_the_generic_carrier_when_the_record_is_gone(): void
    {
        // Records deleted before the relay caught up: fall back, do not fail the row.
        $job = $this->jobWith(invoice: null, user: null);

        $job->handle(['event' => PaymentSuccessEvent::NAME, 'invoice_id' => 999, 'user_id' => 999]);

        self::assertInstanceOf(OutboxDomainEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    public function test_refund_and_dispute_events_are_rehydrated_with_their_payload(): void
    {
        $job = $this->jobWith(invoice: new PaymentInvoice(), user: new User());
        $ids = ['invoice_id' => 7, 'user_id' => 3, 'reversal_id' => 11];

        $job->handle(['event' => PaymentRefundedEvent::NAME, 'balance_debited' => 33.5, 'full' => true] + $ids);
        $refunded = FakeDomainEventDispatcher::$dispatched;
        self::assertInstanceOf(PaymentRefundedEvent::class, $refunded);
        self::assertSame([33.5, true, 11], [$refunded->balanceDebited, $refunded->full, $refunded->reversalId]);

        $job->handle(['event' => PaymentDisputeOpenedEvent::NAME] + $ids);
        self::assertInstanceOf(PaymentDisputeOpenedEvent::class, FakeDomainEventDispatcher::$dispatched);

        $job->handle(['event' => PaymentDisputeResolvedEvent::NAME, 'won' => true] + $ids);
        $resolved = FakeDomainEventDispatcher::$dispatched;
        self::assertInstanceOf(PaymentDisputeResolvedEvent::class, $resolved);
        self::assertTrue($resolved->won);
    }

    public function test_purchase_event_is_rehydrated_with_its_payload(): void
    {
        $job = $this->jobWith(invoice: null, user: new User());
        $payload = ['user_id' => 3, 'amount' => 40.0, 'source' => 'shop', 'reference' => 'order-1', 'ledger_id' => 9];

        $job->handle(['event' => PurchaseCompletedEvent::NAME, 'purchase_id' => 5] + $payload);
        $event = FakeDomainEventDispatcher::$dispatched;
        self::assertInstanceOf(PurchaseCompletedEvent::class, $event);
        self::assertSame([40.0, 'shop', 'order-1', 5, 9], [
            $event->amount,
            $event->source,
            $event->reference,
            $event->purchaseId,
            $event->ledgerId,
        ]);

        $job->handle(['event' => PurchaseCompletedEvent::NAME] + $payload);
        self::assertInstanceOf(OutboxDomainEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    public function test_purchase_refund_event_is_rehydrated_with_its_payload(): void
    {
        $job = $this->jobWith(invoice: null, user: new User());
        $payload = ['user_id' => 3, 'amount' => 40.0, 'source' => 'shop', 'reference' => 'order-1', 'ledger_id' => 12];

        $job->handle(['event' => PurchaseRefundedEvent::NAME, 'purchase_id' => 5] + $payload);
        $event = FakeDomainEventDispatcher::$dispatched;
        self::assertInstanceOf(PurchaseRefundedEvent::class, $event);
        self::assertSame([40.0, 'shop', 'order-1', 5, 12], [
            $event->amount,
            $event->source,
            $event->reference,
            $event->purchaseId,
            $event->ledgerId,
        ]);

        $job->handle(['event' => PurchaseRefundedEvent::NAME] + $payload);
        self::assertInstanceOf(OutboxDomainEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    public function test_reversal_event_without_its_reversal_id_stays_a_generic_carrier(): void
    {
        $job = $this->jobWith(invoice: new PaymentInvoice(), user: new User());

        $job->handle(['event' => PaymentRefundedEvent::NAME, 'invoice_id' => 7, 'user_id' => 3]);

        self::assertInstanceOf(OutboxDomainEvent::class, FakeDomainEventDispatcher::$dispatched);
    }

    private function jobWith(?PaymentInvoice $invoice, ?User $user): DispatchDomainEventJob
    {
        return new class($invoice, $user) extends DispatchDomainEventJob {
            public function __construct(
                private readonly ?PaymentInvoice $invoice,
                private readonly ?User $user,
            ) {
            }

            protected function findInvoice(int $id): ?PaymentInvoice
            {
                return $this->invoice;
            }

            protected function findUser(int $id): ?User
            {
                return $this->user;
            }
        };
    }
}

namespace Flute\Core\Queue\Jobs;

use Flute\Tests\Unit\Core\Queue\Fixtures\FakeDomainEventDispatcher;

if (!function_exists(__NAMESPACE__ . '\events')) {
    /** Namespace-local stub: this test runs without the application container. */
    function events(): FakeDomainEventDispatcher
    {
        return new FakeDomainEventDispatcher();
    }

    function logs(): object
    {
        return new class() {
            public function __call(string $name, array $arguments): void
            {
            }
        };
    }
}
