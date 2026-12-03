<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\RefundService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\ReturningNativeGateway;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Refunds, disputes and racing deliveries against the real database: a running refund total is applied once for the
 * right delta, nothing is announced before its commit, and one payment reported from two places at once is credited once.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayMoneyPathsIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'FakeNative';
    private const SECRET = 'phpunit-s3cr3t/key+2';

    private string $email = '';

    private string $tx = '';

    private ReturningNativeGateway $driver;

    public function test_running_refund_totals_apply_only_what_is_new_and_announce_after_the_commit(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);
            $intake = $app->get(GatewayIntake::class);

            $levels = [];
            events()->addListener(UserChangedEvent::NAME, static function () use (&$levels): void {
                $levels[] = db()->getDriver()->getTransactionLevel();
            });

            $apply = fn(string $amount): string => $intake->apply(
                GatewayEvent::refundedTotal($this->tx, Money::ofMajor($amount, 'RUB')),
                self::ADAPTER,
                'poll',
            )->status->value;

            self::assertSame('accepted', $apply('10.00'));
            self::assertSame(32.0, $this->balance($user->id));

            self::assertSame('accepted', $apply('30.00'));
            self::assertSame(12.0, $this->balance($user->id), 'only the 20 not refunded yet is taken');

            self::assertSame('duplicate', $apply('20.00'), 'a total below what is refunded changes nothing');
            self::assertSame('duplicate', $apply('30.00'));
            self::assertSame(12.0, $this->balance($user->id));

            self::assertSame('accepted', $apply('42.00'));
            self::assertSame(0.0, $this->balance($user->id), 'the full refund takes what is left');
            self::assertSame('rejected', $apply('43.00'), 'more than was paid is refused');

            self::assertSame([1000, 2000, 1200], $this->refunds());
            self::assertSame([0, 0, 0], $levels, 'the balance is announced only after the refund is committed');
        } finally {
            $this->cleanup();
        }
    }

    public function test_refund_inside_a_foreign_transaction_is_refused_and_leaves_nothing_behind(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);

            $announced = 0;
            events()->addListener(UserChangedEvent::NAME, static function () use (&$announced): void {
                $announced++;
            });

            db()->begin();

            try {
                $app->get(RefundService::class)->refund(
                    new PaymentReversal(PaymentReversalType::Refund, $this->tx, 'total:1000', 1000, cumulative: true),
                );
                self::fail('A refund must own its transaction.');
            } catch (LogicException) {
                self::addToAssertionCount(1);
            } finally {
                db()->rollback();
            }

            self::assertSame([], $this->refunds());
            self::assertSame(42.0, $this->balance($user->id));
            self::assertSame(0, $announced);
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_simultaneous_deliveries_of_one_running_total_refund_once(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);

            $out = $this->race([['10.00', 'total'], ['10.00', 'total']]);

            self::assertSame(['200:YES', '200:YES'], $out);
            self::assertSame([1000], $this->refunds());
            self::assertSame(32.0, $this->balance($user->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_different_running_totals_at_once_end_at_the_larger_one(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);

            $out = $this->race([['10.00', 'total'], ['30.00', 'total']]);

            self::assertSame(['200:YES', '200:YES'], $out);
            self::assertSame(3000, array_sum($this->refunds()), 'whichever lands first, 30 is refunded in all');
            self::assertSame(12.0, $this->balance($user->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_one_payment_reported_at_the_old_and_the_new_address_at_once_is_credited_once(): void
    {
        $this->boot();

        try {
            $user = $this->seed();

            $out = $this->race([
                ['42.00', 'legacy-address'],
                ['42.00', 'canonical-address'],
            ]);

            self::assertSame(['200:YES', '200:YES'], $out);
            $this->assertCreditedOnce($user->id);
        } finally {
            $this->cleanup();
        }
    }

    public function test_webhook_and_the_payers_return_racing_for_one_payment_credit_once(): void
    {
        $this->boot();

        try {
            $user = $this->seed();

            $out = $this->race([['42.00', 'webhook'], ['42.00', 'return'], ['42.00', 'return']]);

            self::assertSame(['200:YES', '200:YES', '200:YES'], $out);
            $this->assertCreditedOnce($user->id);
            self::assertCount(1, $this->journalRows(), 'three deliveries, one event');
        } finally {
            $this->cleanup();
        }
    }

    public function test_partial_then_full_refund_and_a_dispute_through_the_intake(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);
            $intake = $app->get(GatewayIntake::class);
            $apply = static fn(GatewayEvent $event): string => $intake->apply(
                $event,
                self::ADAPTER,
                'webhook',
            )->status->value;

            self::assertSame(
                'accepted',
                $apply(GatewayEvent::refund($this->tx, Money::ofMajor('12.00', 'RUB'), 're_1')),
            );
            self::assertSame(30.0, $this->balance($user->id));
            self::assertSame(
                'duplicate',
                $apply(GatewayEvent::refund($this->tx, Money::ofMajor('12.00', 'RUB'), 're_1')),
            );

            self::assertSame(
                'rejected',
                $apply(GatewayEvent::refund($this->tx, Money::ofMajor('12.00', 'USD'), 're_usd')),
                'a refund in another currency than the payment is refused',
            );

            self::assertSame('accepted', $apply(GatewayEvent::refund($this->tx, null, 're_2')));
            self::assertSame(0.0, $this->balance($user->id), 'a refund without an amount takes everything left');
            self::assertSame(
                'rejected',
                $apply(GatewayEvent::refund($this->tx, Money::ofMajor('1.00', 'RUB'), 're_3')),
            );

            self::assertSame(
                'accepted',
                $apply(GatewayEvent::disputeOpened($this->tx, 'dp_1:opened', reason: 'fraud')),
            );
            self::assertSame('accepted', $apply(GatewayEvent::disputeLost($this->tx, 'dp_1:lost')));
            self::assertSame('duplicate', $apply(GatewayEvent::disputeLost($this->tx, 'dp_1:lost')));
            self::assertSame(0.0, $this->balance($user->id), 'nothing is left on the balance to take back twice');
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id), 'no debt, no purchase block');

            self::assertSame([1200, 3000], $this->refunds());
        } finally {
            $this->cleanup();
        }
    }

    public function test_lost_dispute_of_spent_money_leaves_a_debt_and_blocks_purchases(): void
    {
        $app = $this->boot();

        try {
            $user = $this->seedPaid($app);
            user()->unbalance(40.0, $user, 'shop');
            $intake = $app->get(GatewayIntake::class);

            $outcome = $intake->apply(GatewayEvent::disputeLost($this->tx, 'dp_2:lost'), self::ADAPTER, 'webhook');

            self::assertSame('accepted', $outcome->status->value);
            self::assertSame(-40.0, $this->balance($user->id));
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));
        } finally {
            $this->cleanup();
        }
    }

    private function boot(?string $uri = null, string $method = 'POST'): App
    {
        $app = $this->bootApp($uri ?? '/api/payments/' . self::ADAPTER . '/webhook', $method);
        $app->get(DatabaseConnection::class)->getOrm();

        $this->driver = new ReturningNativeGateway();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->email = 'phpunit_paths_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->tx = 'phpunit_paths_' . bin2hex(random_bytes(8));
        $this->cleanup();

        return $app;
    }

    private function seed(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Paths';
        $user->email = $this->email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Native ' . bin2hex(random_bytes(4));
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings(['secret' => self::SECRET]);
        $gateway->save();

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = self::ADAPTER;
        $invoice->transactionId = $this->tx;
        $invoice->amount = 42.0;
        $invoice->originalAmount = 42.0;
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = false;
        $invoice->save();

        return $user;
    }

    /** A user whose invoice of 42 is paid and credited through the real credit path. */
    private function seedPaid(App $app): User
    {
        $user = $this->seed();
        $paid = $app->get(GatewayIntake::class)->apply(
            GatewayEvent::paid($this->tx, '42.00', 'evt_paid'),
            self::ADAPTER,
            'webhook',
        );

        self::assertSame('accepted', $paid->status->value);
        self::assertSame(42.0, $this->balance($user->id));

        return $user;
    }

    /**
     * Deliver signed notifications from separate processes at one instant.
     *
     * @param list<array{0: string, 1: string}> $deliveries [amount, worker mode]
     *
     * @return list<string> worker outputs
     */
    private function race(array $deliveries): array
    {
        $startAt = (string) ( microtime(true) + 2.5 );
        $procs = [];
        $pipes = [];

        foreach ($deliveries as $i => [$amount, $mode]) {
            $procs[$i] = proc_open(
                [
                    PHP_BINARY,
                    __DIR__ . '/Fixtures/gateway-intake-race-worker.php',
                    $startAt,
                    self::ADAPTER,
                    $this->tx,
                    $amount,
                    self::SECRET,
                    $mode,
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            if ($out[$i] === '') {
                $out[$i] = 'no output: ' . $err;
            }
        }

        return $out;
    }

    private function assertCreditedOnce(int $userId): void
    {
        self::assertSame(1, (int) $this->invoice()['is_paid']);
        self::assertSame('paid', $this->invoice()['status']);
        self::assertSame(42.0, $this->balance($userId));
        self::assertCount(
            1,
            db()->select()->from('balance_histories')->where('user_id', $userId)->run()->fetchAll(),
            'exactly one top-up row, wherever the gateway reported the payment',
        );
    }

    /** @return list<array<string, mixed>> */
    private function journalRows(): array
    {
        return db()->select()->from('payment_webhook_events')->where('gateway', self::ADAPTER)->run()->fetchAll();
    }

    /** @return list<int> refunded amounts (minor units of the invoice currency), oldest first */
    private function refunds(): array
    {
        $rows = db()
            ->select('r.gateway_amount_minor')
            ->from('payment_reversals AS r')
            ->innerJoin('payment_invoices', 'i')
            ->on('i.id', 'r.invoice_id')
            ->where('i.transaction_id', $this->tx)
            ->where('r.type', 'refund')
            ->orderBy('r.id')
            ->run()
            ->fetchAll();

        return array_map(static fn(array $row): int => (int) $row['gateway_amount_minor'], $rows);
    }

    /** @return array<string, mixed> the invoice row as the database has it */
    private function invoice(): array
    {
        return db()->select()->from('payment_invoices')->where('transaction_id', $this->tx)->run()->fetch();
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    private function cleanup(): void
    {
        GatewaySandbox::refillInvalidAttempts(self::ADAPTER, '198.51.100.20');
        db()->delete('payment_webhook_events')->where('gateway', self::ADAPTER)->run();

        foreach (AuditLog::query()->where(['entityId' => $this->tx])->fetchAll() as $entry) {
            $entry->delete();
        }

        $userId = db()->select('id')->from('users')->where('email', $this->email)->run()->fetchColumn();
        if ($userId !== false && $userId !== null) {
            $invoices = db()
                ->select('id')
                ->from('payment_invoices')
                ->where('user_id', (int) $userId)
                ->run()
                ->fetchAll();
            $ids = array_map(static fn(array $row): int => (int) $row['id'], $invoices);
            if ($ids !== []) {
                db()->delete('payment_reversals')->where('invoice_id', 'IN', new Parameter($ids))->run();
            }
            db()
                ->delete('payment_chargebacks')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('balance_histories')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('notifications')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('payment_invoices')
                ->where('user_id', (int) $userId)
                ->run();
            db()
                ->delete('user_blocks')
                ->where('user_id', (int) $userId)
                ->run();
        }

        db()->delete('payment_invoices')->where('transaction_id', $this->tx)->run();
        db()->delete('payment_gateways')->where('adapter', self::ADAPTER)->run();

        if ($userId !== false && $userId !== null) {
            db()
                ->delete('users')
                ->where('id', (int) $userId)
                ->run();
        }
    }
}
