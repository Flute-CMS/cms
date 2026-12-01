<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType as T;
use Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent;
use Flute\Core\Modules\Payments\Events\PaymentRefundedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Integration\Core\Fixtures\FakeGateway;
use Flute\Tests\Integration\Core\Fixtures\FakeGatewayFactory;
use Flute\Tests\Integration\Core\Fixtures\FakeReversalDriver;
use Flute\Tests\Integration\Core\Fixtures\OmnipayPHPUnitFakeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Contracts\EventDispatcher\Event;

/** One event per applied refund or dispute, after the commit, mirrored by an outbox row. Every invoice here paid 100 and credited 110. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentReversalEventsIntegrationTest extends IntegrationTestCase
{
    private const NAMES = [
        PaymentRefundedEvent::NAME,
        PaymentDisputeOpenedEvent::NAME,
        PaymentDisputeResolvedEvent::NAME,
    ];

    /** @var list<int> */
    private array $users = [];

    /** @var list<array{event: Event, level: int}> */
    private array $heard = [];

    public function test_each_applied_refund_is_announced_once_after_the_commit_with_its_outbox_row(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(200.0);

        try {
            self::assertSame('payment.refunded', PaymentRefundedEvent::NAME);

            $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000));
            $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000)); // the gateway repeats itself
            $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r2', 7000));

            self::assertCount(2, $this->heard);
            [$partial, $last] = array_column($this->heard, 'event');
            self::assertInstanceOf(PaymentRefundedEvent::class, $partial);
            self::assertInstanceOf(PaymentRefundedEvent::class, $last);

            self::assertSame($this->invoiceId($tx), $partial->invoice->id);
            self::assertSame($user->id, $partial->user->id);
            self::assertSame(33.0, $partial->balanceDebited);
            self::assertFalse($partial->full);
            self::assertSame($this->reversalId($tx, 'evt_r1'), $partial->reversalId);

            self::assertSame(77.0, $last->balanceDebited);
            self::assertTrue($last->full);
            self::assertSame($this->reversalId($tx, 'evt_r2'), $last->reversalId);

            self::assertSame([0, 0], array_column($this->heard, 'level'), 'listeners run after the commit');

            $outbox = $this->outbox($tx);
            self::assertSame(['payment.refunded', 'payment.refunded'], array_column($outbox, 'event'));
            self::assertSame(DispatchDomainEventJob::class, $outbox[0]['payload']['queue_job']);
            // JSON drops the zero fraction of 33.0, so the amount is compared by value.
            self::assertEquals(
                [
                    'event' => 'payment.refunded',
                    'invoice_id' => $this->invoiceId($tx),
                    'user_id' => $user->id,
                    'reversal_id' => $partial->reversalId,
                    'balance_debited' => 33.0,
                    'full' => false,
                ],
                $outbox[0]['payload']['data'],
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_refused_refund_announces_nothing_and_leaves_no_outbox_row(): void
    {
        $this->boot();
        [, $tx] = $this->paidInvoice(200.0);

        try {
            try {
                $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_over', 10001));
                self::fail('A refund above the payment must be refused.');
            } catch (PaymentException) {
                self::addToAssertionCount(1);
            }

            self::assertSame([], $this->heard);
            self::assertSame([], $this->outbox($tx));
        } finally {
            $this->cleanup();
        }
    }

    public function test_failing_listener_does_not_undo_the_refund(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(200.0);
        events()->addListener(PaymentRefundedEvent::NAME, static function (): never {
            throw new RuntimeException('listener down');
        });

        try {
            self::assertTrue($this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000)));
            self::assertSame(277.0, $this->balance($user));
            self::assertCount(1, $this->outbox($tx), 'the relay still delivers what the listener missed');
        } finally {
            $this->cleanup();
        }
    }

    public function test_dispute_opened_then_won_and_opened_then_lost_announce_their_pairs(): void
    {
        $this->boot();
        [, $won] = $this->paidInvoice(0.0);
        [, $lost] = $this->paidInvoice(0.0);

        try {
            self::assertSame('payment.dispute_opened', PaymentDisputeOpenedEvent::NAME);
            self::assertSame('payment.dispute_resolved', PaymentDisputeResolvedEvent::NAME);

            $this->apply(new PaymentReversal(T::DisputeOpened, $won, 'dp_1:opened'));
            $this->apply(new PaymentReversal(T::DisputeOpened, $won, 'dp_1:opened'));
            $this->apply(new PaymentReversal(T::DisputeWon, $won, 'dp_1:won'));
            $this->apply(new PaymentReversal(T::DisputeOpened, $lost, 'dp_2:opened'));
            $this->apply(new PaymentReversal(T::DisputeLost, $lost, 'dp_2:lost'));
            $this->apply(new PaymentReversal(T::DisputeLost, $lost, 'dp_2:lost'));

            $events = array_column($this->heard, 'event');
            self::assertSame(
                [
                    PaymentDisputeOpenedEvent::class,
                    PaymentDisputeResolvedEvent::class,
                    PaymentDisputeOpenedEvent::class,
                    PaymentDisputeResolvedEvent::class,
                ],
                array_map(static fn(Event $event): string => $event::class, $events),
            );
            [$opened, $resolvedWon, , $resolvedLost] = $events;
            self::assertInstanceOf(PaymentDisputeOpenedEvent::class, $opened);
            self::assertInstanceOf(PaymentDisputeResolvedEvent::class, $resolvedWon);
            self::assertInstanceOf(PaymentDisputeResolvedEvent::class, $resolvedLost);
            self::assertSame($this->invoiceId($won), $opened->invoice->id);
            self::assertSame($this->reversalId($won, 'dp_1:opened'), $opened->reversalId);
            self::assertTrue($resolvedWon->won);
            self::assertSame($this->reversalId($won, 'dp_1:won'), $resolvedWon->reversalId);
            self::assertFalse($resolvedLost->won);
            self::assertSame($this->reversalId($lost, 'dp_2:lost'), $resolvedLost->reversalId);
            self::assertSame([0, 0, 0, 0], array_column($this->heard, 'level'));

            self::assertSame(
                ['payment.dispute_opened', 'payment.dispute_resolved'],
                array_column($this->outbox($won), 'event'),
            );
            $resolved = $this->outbox($lost)[1]['payload']['data'];
            self::assertFalse($resolved['won']);
            self::assertSame($resolvedLost->reversalId, $resolved['reversal_id']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_admin_chargeback_shortcut_announces_a_lost_dispute_once(): void
    {
        $this->boot();
        [, $tx] = $this->paidInvoice(0.0);

        try {
            payments()->processor()->markChargeback($tx, 'fraud');
            payments()->processor()->markChargeback($tx, 'fraud');

            self::assertCount(1, $this->heard);
            self::assertInstanceOf(PaymentDisputeResolvedEvent::class, $this->heard[0]['event']);
            self::assertFalse($this->heard[0]['event']->won);
        } finally {
            $this->cleanup();
        }
    }

    public function test_legacy_driver_reporting_a_refund_announces_the_same_event(): void
    {
        $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();
        $this->listen();
        if (!class_exists('\\Omnipay\\PHPUnitFake\\Gateway', false)) {
            class_alias(OmnipayPHPUnitFakeGateway::class, '\\Omnipay\\PHPUnitFake\\Gateway');
        }
        app(PaymentDriverFactory::class)->register('PHPUnitFakeReversal', FakeReversalDriver::class);

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Reversal Events ' . bin2hex(random_bytes(4));
        $gateway->adapter = 'PHPUnitFake';
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->save();

        [$user, $tx] = $this->paidInvoice(0.0, 'PHPUnitFake');

        try {
            $processor = new PaymentProcessor(new FakeGatewayFactory(new FakeGateway()), new EventDispatcher());
            request()->setMethod('POST');
            request()->request->replace([
                'invoice_id' => $tx,
                'amount' => '100.00',
                'event' => 'refund',
                'event_id' => 're_webhook_1',
                'amount_minor' => '5000',
            ]);

            $processor->handlePayment('PHPUnitFake');
            $processor->handlePayment('PHPUnitFake');

            self::assertCount(1, $this->heard);
            $event = $this->heard[0]['event'];
            self::assertInstanceOf(PaymentRefundedEvent::class, $event);
            self::assertSame($user->id, $event->user->id);
            self::assertSame('PHPUnitFake', $event->invoice->gateway);
            self::assertSame(55.0, $event->balanceDebited);
            self::assertFalse($event->full);
            self::assertCount(1, $this->outbox($tx));
        } finally {
            $this->cleanup();
            db()->delete('payment_gateways', ['id' => $gateway->id])->run();
        }
    }

    public function test_outbox_row_is_relayed_as_the_typed_event(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(200.0);

        try {
            $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000));
            $this->heard = [];

            ( new DispatchDomainEventJob() )->handle($this->outbox($tx)[0]['payload']['data']);

            self::assertCount(1, $this->heard);
            $event = $this->heard[0]['event'];
            self::assertInstanceOf(PaymentRefundedEvent::class, $event);
            self::assertSame($user->id, $event->user->id);
            self::assertSame(33.0, $event->balanceDebited);
            self::assertSame($this->reversalId($tx, 'evt_r1'), $event->reversalId);
        } finally {
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->listen();
    }

    private function listen(): void
    {
        foreach (self::NAMES as $name) {
            events()->addListener($name, function (Event $event): void {
                $this->heard[] = ['event' => $event, 'level' => db()->getDriver()->getTransactionLevel()];
            });
        }
    }

    private function apply(PaymentReversal $reversal): bool
    {
        return payments()->processor()->applyReversal($reversal);
    }

    /** @return array{0: User, 1: string} a user with a paid 100 invoice that credited 110 */
    private function paidInvoice(float $startBalance, string $gateway = 'phpunit'): array
    {
        $user = new User();
        $user->name = 'PHPUnit Reversal Events';
        $user->email = 'phpunit_rv_events_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $startBalance;
        $user->save();
        $this->users[] = $user->id;

        $tx = 'phpunit-rve-' . bin2hex(random_bytes(4));
        db()
            ->insert('payment_invoices')
            ->values([
                'gateway' => $gateway,
                'transaction_id' => $tx,
                'amount' => 100,
                'original_amount' => 100,
                'is_paid' => 1,
                'paid_at' => new DateTimeImmutable(),
                'user_id' => $user->id,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        user()->topup(110.0, $user, 'payment', null, BalanceHistoryMeta::make()->invoiceId($this->invoiceId($tx)));

        return [$user, $tx];
    }

    private function invoiceId(string $tx): int
    {
        return (int) db()->select('id')->from('payment_invoices')->where('transaction_id', $tx)->run()->fetchColumn();
    }

    private function reversalId(string $tx, string $eventId): int
    {
        return (int) db()
            ->select('id')
            ->from('payment_reversals')
            ->where('invoice_id', $this->invoiceId($tx))
            ->where('event_id', $eventId)
            ->run()
            ->fetchColumn();
    }

    /** @return list<array{event: string, payload: array<string, mixed>}> outbox rows of the invoice, oldest first */
    private function outbox(string $tx): array
    {
        $rows = db()
            ->select('event', 'payload')
            ->from('outbox_events')
            ->where('event', 'IN', new \Cycle\Database\Injection\Parameter(self::NAMES))
            ->where('payload', 'REGEXP', self::jsonNumber('invoice_id', $this->invoiceId($tx)))
            ->orderBy('id', 'ASC')
            ->fetchAll();

        return array_map(static fn(array $row): array => [
            'event' => (string) $row['event'],
            'payload' => (array) json_decode((string) $row['payload'], true),
        ], $rows);
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }

    private function cleanup(): void
    {
        $db = db();
        foreach ($this->users as $id) {
            $invoices = $db->select('id')->from('payment_invoices')->where('user_id', $id)->fetchAll();
            foreach ($invoices as $invoice) {
                $db
                    ->delete('outbox_events')
                    ->where('payload', 'REGEXP', self::jsonNumber('invoice_id', (int) $invoice['id']))
                    ->run();
            }
            $db->delete('payment_chargebacks', ['user_id' => $id])->run();
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('user_blocks', ['user_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
    }
}
