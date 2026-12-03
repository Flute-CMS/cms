<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType as T;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\ReversalLedger;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Integration\Core\Fixtures\FakeGateway;
use Flute\Tests\Integration\Core\Fixtures\FakeGatewayFactory;
use Flute\Tests\Integration\Core\Fixtures\FakeReversalDriver;
use Flute\Tests\Integration\Core\Fixtures\OmnipayPHPUnitFakeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** Refunds and the dispute lifecycle. Every invoice here paid 100 and credited 110 (a 10% bonus), as PaymentCreditor leaves it. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentReversalIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    public function test_partial_refunds_debit_proportionally_and_cannot_exceed_the_payment(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(200.0);

        try {
            self::assertTrue($this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000)));
            self::assertSame(277.0, $this->balance($user)); // 30% of 110 = 33
            self::assertSame('partially_refunded', ReversalLedger::refundStatus($this->invoiceId($tx), 10000, 2));

            self::assertFalse($this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r1', 3000)));
            self::assertSame(277.0, $this->balance($user));

            $this->assertRejected(new PaymentReversal(T::Refund, $tx, 'evt_r2', 7001));

            // The last refund takes what is left of the credit — no rounding cent stays.
            self::assertTrue($this->apply(new PaymentReversal(T::Refund, $tx, 'evt_r3', 7000)));
            self::assertSame(200.0, $this->balance($user));
            self::assertSame('refunded', ReversalLedger::refundStatus($this->invoiceId($tx), 10000, 2));
            $this->assertRejected(new PaymentReversal(T::Refund, $tx, 'evt_r4', 1));

            self::assertSame(
                2,
                BalanceHistory::query()
                    ->where(['user_id' => $user->id, 'type' => BalanceHistory::TYPE_REFUND])
                    ->count(),
            );
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_refund_counts_the_gateway_fee_the_payer_paid(): void
    {
        $this->boot();
        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Fee ' . bin2hex(random_bytes(4));
        $gateway->adapter = 'PHPUnitFee' . bin2hex(random_bytes(4));
        $gateway->enabled = true;
        $gateway->fee = 5.0;
        $gateway->bonus = 0.0;
        $gateway->save();

        [$user, $tx] = $this->paidInvoice(0.0, gateway: $gateway->adapter);

        try {
            // The gateway charged 100 + 5% = 105: half of that takes half of the 110 credit.
            self::assertTrue($this->apply(new PaymentReversal(T::Refund, $tx, 'fee_r1', 5250)));
            self::assertSame(55.0, $this->balance($user));
            self::assertTrue($this->apply(new PaymentReversal(T::Refund, $tx, 'fee_r2', 5250)));
            self::assertSame(0.0, $this->balance($user));
            $this->assertRejected(new PaymentReversal(T::Refund, $tx, 'fee_r3', 1));
        } finally {
            $this->cleanup();
            db()->delete('payment_gateways', ['id' => $gateway->id])->run();
        }
    }

    public function test_refund_never_blocks_even_into_a_negative_balance(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(0.0, spent: 100.0);

        try {
            $this->apply(new PaymentReversal(T::Refund, $tx, 'evt_full'));
            self::assertSame(-100.0, $this->balance($user));
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
            user()->topup(150.0, $user, 'admin');
            user()->unbalance(10.0, $user, 'shop');
            self::assertSame(40.0, $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_dispute_opened_without_debit_then_lost(): void
    {
        $this->boot();
        config()->set('lk.dispute_debit_on_open', false);
        [$user, $tx] = $this->paidInvoice(0.0, spent: 50.0);

        try {
            $this->apply(new PaymentReversal(T::DisputeOpened, $tx, 'dp_1_created'));
            self::assertSame(60.0, $this->balance($user));
            self::assertSame(PaymentChargeback::STATUS_OPENED, $this->dispute($tx)->status);
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));

            $this->apply(new PaymentReversal(T::DisputeLost, $tx, 'dp_1_closed'));
            self::assertSame(-50.0, $this->balance($user));
            self::assertSame(PaymentChargeback::STATUS_LOST, $this->dispute($tx)->status);
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));

            // A refund after a lost dispute would take the money twice.
            $this->assertRejected(new PaymentReversal(T::Refund, $tx, 'late_refund'));
        } finally {
            $this->cleanup();
        }
    }

    public function test_dispute_debited_on_open_is_returned_when_won(): void
    {
        $this->boot();
        config()->set('lk.dispute_debit_on_open', true);
        [$user, $tx] = $this->paidInvoice(0.0, spent: 50.0);

        try {
            $this->apply(new PaymentReversal(T::DisputeOpened, $tx, 'dp_2_created'));
            self::assertSame(-50.0, $this->balance($user));
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));

            $this->apply(new PaymentReversal(T::DisputeWon, $tx, 'dp_2_won'));
            self::assertSame(60.0, $this->balance($user));
            self::assertSame(PaymentChargeback::STATUS_WON, $this->dispute($tx)->status);
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));

            // Replayed "won" must not credit twice.
            self::assertFalse($this->apply(new PaymentReversal(T::DisputeWon, $tx, 'dp_2_won')));
            self::assertSame(60.0, $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_webhook_with_a_reversal_driver_refunds_once_and_credits_nothing(): void
    {
        $this->bootApp('/api/lk/handle/PHPUnitFake', 'POST')->get(DatabaseConnection::class)->getOrm();
        if (!class_exists('\\Omnipay\\PHPUnitFake\\Gateway', false)) {
            class_alias(OmnipayPHPUnitFakeGateway::class, '\\Omnipay\\PHPUnitFake\\Gateway');
        }
        app(PaymentDriverFactory::class)->register('PHPUnitFakeReversal', FakeReversalDriver::class);

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Reversal ' . bin2hex(random_bytes(4));
        $gateway->adapter = 'PHPUnitFake';
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->save();

        [$user, $tx] = $this->paidInvoice(0.0, gateway: 'PHPUnitFake');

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
            $processor->handlePayment('PHPUnitFake'); // PSP retry of the same event

            self::assertSame(55.0, $this->balance($user));
            self::assertSame(
                1,
                db()->select()->from('payment_reversals')->where('invoice_id', $this->invoiceId($tx))->count(),
            );
        } finally {
            $this->cleanup();
            db()->delete('payment_gateways', ['id' => $gateway->id])->run();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    private function apply(PaymentReversal $reversal): bool
    {
        return payments()->processor()->applyReversal($reversal);
    }

    private function assertRejected(PaymentReversal $reversal): void
    {
        try {
            $this->apply($reversal);
            self::fail('Reversal must be rejected: ' . $reversal->gatewayEventId);
        } catch (PaymentException) {
            self::addToAssertionCount(1);
        }
    }

    /** @return array{0: User, 1: string} a user with a paid 100 invoice that credited 110 */
    private function paidInvoice(float $startBalance, float $spent = 0.0, string $gateway = 'phpunit'): array
    {
        $user = new User();
        $user->name = 'PHPUnit Reversal';
        $user->email = 'phpunit_reversal_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $startBalance;
        $user->save();
        $this->users[] = $user->id;

        $tx = 'phpunit-rv-' . bin2hex(random_bytes(4));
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
        if ($spent > 0) {
            user()->unbalance($spent, $user, 'shop');
        }

        return [$user, $tx];
    }

    private function invoiceId(string $tx): int
    {
        return (int) db()->select('id')->from('payment_invoices')->where('transaction_id', $tx)->run()->fetchColumn();
    }

    private function dispute(string $tx): PaymentChargeback
    {
        $row = PaymentChargeback::findOne(['invoice_id' => $this->invoiceId($tx)]);
        self::assertInstanceOf(PaymentChargeback::class, $row);
        orm()->getHeap()->detach($row);

        return PaymentChargeback::findOne(['invoice_id' => $this->invoiceId($tx)]);
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }

    private function cleanup(): void
    {
        $db = db();
        foreach ($this->users as $id) {
            $db->delete('payment_chargebacks', ['user_id' => $id])->run();
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('user_blocks', ['user_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
    }
}
