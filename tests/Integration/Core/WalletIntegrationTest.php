<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Services\BalanceTransferService;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Balance transfers and chargebacks against a real database; race tests run two worker processes at the same instant.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WalletIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    public function test_transfer_limits_self_and_insufficient_funds(): void
    {
        $this->boot();
        $this->transferConfig([
            'transfer_min' => 5,
            'transfer_max' => 100,
            'transfer_daily_limit' => 150,
            'transfer_fee_percent' => 10,
        ]);
        $service = app(BalanceTransferService::class);
        $a = $this->user(500);
        $b = $this->user(0);

        try {
            $this->assertRefused(static fn() => $service->transfer($a, $a, 10), 'wallet.errors.transfer_self');
            $this->assertRefused(static fn() => $service->transfer($a, $b, 4.99), 'wallet.errors.transfer_min');
            $this->assertRefused(static fn() => $service->transfer($a, $b, 100.01), 'wallet.errors.transfer_max');

            $result = $service->transfer($a, $b, 100);
            self::assertSame(['amount' => 100.0, 'fee' => 10.0, 'balance' => 390.0], $result);
            self::assertSame(100.0, $this->balance($b->id));

            // 110 debited so far; another 50 (+5 fee) would exceed the 150 daily cap.
            $this->assertRefused(static fn() => $service->transfer($a, $b, 50), 'wallet.errors.transfer_daily');

            $this->assertRefused(static fn() => $service->transfer($b, $a, 99), 'wallet.errors.insufficient');
            self::assertSame(100.0, $this->balance($b->id));

            $rows = BalanceHistory::query()
                ->where('type', BalanceHistory::TYPE_TRANSFER)
                ->where('user_id', 'in', new Parameter([$a->id, $b->id]))
                ->fetchAll();
            self::assertCount(2, $rows);
            self::assertSame(-10.0, round(array_sum(array_map(static fn($r) => $r->amount, $rows)), 2));

            config()->set('lk.transfer_enabled', false);
            $this->assertRefused(static fn() => $service->transfer($a, $b, 10), 'wallet.errors.transfer_disabled');
        } finally {
            $this->cleanup();
        }
    }

    public function test_opposite_transfers_at_once_do_not_deadlock_or_lose_money(): void
    {
        $this->boot();
        $a = $this->user(100);
        $b = $this->user(100);

        try {
            $results = $this->race([
                [(string) $a->id, (string) $b->id, '30'],
                [(string) $b->id, (string) $a->id, '20'],
            ]);

            self::assertSame(['ok', 'ok'], $results);
            self::assertSame(90.0, $this->balance($a->id));
            self::assertSame(110.0, $this->balance($b->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_concurrent_transfers_cannot_overdraw_the_sender(): void
    {
        $this->boot();
        $a = $this->user(100);
        $b = $this->user(0);
        $c = $this->user(0);

        try {
            $results = $this->race([
                [(string) $a->id, (string) $b->id, '70'],
                [(string) $a->id, (string) $c->id, '70'],
            ]);

            self::assertSame(
                1,
                count(array_filter($results, static fn(string $r): bool => $r === 'ok')),
                implode(' | ', $results),
            );
            self::assertSame(30.0, $this->balance($a->id));
            self::assertSame(70.0, $this->balance($b->id) + $this->balance($c->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_chargeback_debits_blocks_purchases_and_is_idempotent(): void
    {
        $this->boot();
        $this->transferConfig();
        $user = $this->user(0);
        $other = $this->user(0);
        $tx = $this->invoice($user, true);

        try {
            // What PaymentCreditor leaves behind: the topup ledger row of that invoice (bonus included).
            $invoiceId = (int) db()
                ->select('id')
                ->from('payment_invoices')
                ->where('transaction_id', $tx)
                ->run()
                ->fetchColumn();
            user()->topup(110.0, $user, 'payment', null, BalanceHistoryMeta::make()->invoiceId($invoiceId));
            user()->unbalance(80.0, $user, 'shop', 'spent before the chargeback');

            $chargeback = payments()->processor()->markChargeback($tx, 'phpunit');
            self::assertSame(110.0, $chargeback->amount);
            self::assertSame(-80.0, $this->balance($user->id));
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));
            self::assertSame(
                1,
                BalanceHistory::query()
                    ->where([
                        'user_id' => $user->id,
                        'type' => BalanceHistory::TYPE_CHARGEBACK,
                    ])
                    ->count(),
            );

            $again = payments()->processor()->markChargeback($tx, 'replayed webhook');
            self::assertSame($chargeback->id, $again->id);
            self::assertSame(-80.0, $this->balance($user->id));

            $this->assertRefused(
                static fn() => user()->unbalance(1.0, $user, 'shop'),
                'wallet.errors.purchases_blocked',
            );
            $this->assertRefused(
                static fn() => app(BalanceTransferService::class)->transfer($user, $other, 1),
                'wallet.errors.purchases_blocked',
            );

            self::assertSame(1, app(ChargebackService::class)->unblock($user));
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
            user()->topup(100.0, $user, 'admin');
            user()->unbalance(1.0, $user, 'shop');
            self::assertSame(19.0, $this->balance($user->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_chargeback_that_leaves_no_debt_is_recorded_without_blocking(): void
    {
        $this->boot();
        $user = $this->user(250);
        $tx = $this->invoice($user, true);
        $this->staff();

        try {
            $chargeback = payments()->processor()->markChargeback($tx, 'phpunit');

            self::assertSame(150.0, $this->balance($user->id));
            self::assertNotNull($chargeback->resolvedAt);
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
            self::assertSame(1, db()->select()->from('payment_chargebacks')->where('user_id', $user->id)->count());
            self::assertSame(
                1,
                BalanceHistory::query()
                    ->where([
                        'user_id' => $user->id,
                        'type' => BalanceHistory::TYPE_CHARGEBACK,
                    ])
                    ->count(),
            );
            $logged = (array) json_decode(
                (string) db()
                    ->select('payload')
                    ->from('audit_logs')
                    ->where('action', 'payment.dispute_lost')
                    ->where('entity_id', $tx)
                    ->run()
                    ->fetchColumn(),
                true,
            );
            self::assertFalse($logged['purchases_blocked']);
            self::assertGreaterThan(
                0,
                db()
                    ->select()
                    ->from('notifications')
                    ->where('content', 'like', '%' . $tx . '%')
                    ->count(),
            );

            user()->unbalance(10.0, $user, 'shop');
            self::assertSame(140.0, $this->balance($user->id));
        } finally {
            db()->delete('audit_logs', ['entity_id' => $tx])->run();
            db()->delete('notifications', ['content' => ['like' => '%' . $tx . '%']])->run();
            $this->cleanup();
        }
    }

    public function test_top_up_that_settles_the_debt_lifts_the_block_but_not_the_ban(): void
    {
        $this->boot();
        config()->set('lk.chargeback_auto_ban', true);
        $user = $this->user(0);
        $tx = $this->invoice($user, true);

        try {
            payments()->processor()->markChargeback($tx, 'phpunit');
            // No ledger row for this invoice: the invoice amount (100) is taken back.
            self::assertSame(-100.0, $this->balance($user->id));
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));

            // Top-ups stay open to a blocked user; a partial one keeps the block.
            user()->topup(60.0, $user, 'payment');
            self::assertTrue(ChargebackService::isPurchaseBlocked($user->id));

            user()->topup(40.0, $user, 'payment');
            self::assertSame(0.0, $this->balance($user->id));
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
            self::assertSame(
                1,
                db()
                    ->select()
                    ->from('audit_logs')
                    ->where('action', 'payment.purchases_auto_unblocked')
                    ->where('entity_id', (string) $user->id)
                    ->count(),
            );

            // The chargeback ban is a moderation decision and survives the settlement.
            self::assertSame(1, db()->select()->from('user_blocks')->where('user_id', $user->id)->count());
        } finally {
            db()->delete('audit_logs', [
                'entity_id' => (string) $user->id,
                'action' => 'payment.purchases_auto_unblocked',
            ])->run();
            $this->cleanup();
        }
    }

    public function test_balance_changed_by_sql_earlier_in_the_request_is_not_overwritten(): void
    {
        $this->boot();
        $user = $this->user(100);

        try {
            // Load the entity into the ORM heap, then move the balance behind its back.
            $entity = User::findByPK($user->id);
            self::assertSame(100.0, (float) $entity->balance);
            db()->update('users', ['balance' => 500], ['id' => $user->id])->run();

            user()->topup(10.0, $entity, 'phpunit');
            self::assertSame(510.0, $this->balance($user->id));

            db()->update('users', ['balance' => 50], ['id' => $user->id])->run();
            user()->unbalance(20.0, $entity, 'phpunit');
            self::assertSame(30.0, $this->balance($user->id));
            self::assertSame(30.0, (float) $entity->balance);

            db()->update('users', ['balance' => 5], ['id' => $user->id])->run();
            try {
                user()->unbalance(20.0, $entity, 'phpunit');
                self::fail('A debit above the stored balance must be refused.');
            } catch (\Flute\Core\Exceptions\BalanceNotEnoughException $e) {
                self::assertSame(15.0, $e->getNeededSum());
            }

            user()->adminAdjustBalance(42.0, $entity, 'phpunit');
            self::assertSame(42.0, $this->balance($user->id));
            self::assertSame(37.0, round(
                (float) BalanceHistory::query()
                    ->where(['user_id' => $user->id, 'type' => BalanceHistory::TYPE_ADMIN])
                    ->fetchOne()
                    ->amount,
                2,
            ));
        } finally {
            $this->cleanup();
        }
    }

    public function test_chargeback_of_unpaid_invoice_is_refused(): void
    {
        $this->boot();
        $user = $this->user(0);
        $tx = $this->invoice($user, false);

        try {
            $this->expectException(PaymentException::class);
            payments()->processor()->markChargeback($tx);
        } finally {
            self::assertFalse(ChargebackService::isPurchaseBlocked($user->id));
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    /** @param array<string, int|float> $overrides */
    private function transferConfig(array $overrides = []): void
    {
        $defaults = [
            'transfer_enabled' => true,
            'transfer_min' => 1,
            'transfer_max' => 0,
            'transfer_daily_limit' => 0,
            'transfer_fee_percent' => 0,
        ];
        foreach ($overrides + $defaults as $key => $value) {
            config()->set('lk.' . $key, $value);
        }
    }

    private function user(float $balance): User
    {
        $user = new User();
        $user->name = 'PHPUnit Wallet';
        $user->email = 'phpunit_wallet_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $balance;
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    /** Someone to tell: a fresh install has the owner's role and nobody in it. */
    private function staff(): void
    {
        $role = db()
            ->select('rp.role_id')
            ->from('role_permissions AS rp')
            ->innerJoin('permissions', 'p')
            ->on('p.id', 'rp.permission_id')
            ->where('p.name', 'admin.boss')
            ->run()
            ->fetchColumn();
        db()
            ->insert('user_roles')
            ->values(['user_id' => $this->user(0)->id, 'role_id' => (int) $role])
            ->run();
    }

    private function invoice(User $user, bool $paid): string
    {
        $tx = 'phpunit-cb-' . bin2hex(random_bytes(4));
        db()
            ->insert('payment_invoices')
            ->values([
                'gateway' => 'phpunit',
                'transaction_id' => $tx,
                'amount' => 100,
                'original_amount' => 100,
                'is_paid' => $paid ? 1 : 0,
                'paid_at' => $paid ? new DateTimeImmutable() : null,
                'user_id' => $user->id,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();

        return $tx;
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    private function assertRefused(callable $fn, string $messageKey): void
    {
        try {
            $fn();
            self::fail('Expected refusal: ' . $messageKey);
        } catch (WalletException $e) {
            self::assertStringStartsWith(
                mb_substr(__($messageKey, [':min' => '', ':max' => '', ':left' => '']), 0, 12),
                $e->getMessage(),
            );
        }
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $jobs [fromId, toId, amount]
     * @return list<string> worker outputs, in job order
     */
    private function race(array $jobs): array
    {
        $startAt = (string) ( microtime(true) + 1.5 );
        $worker = __DIR__ . '/Fixtures/wallet-race-worker.php';
        $procs = [];
        $pipes = [];

        foreach ($jobs as $i => $args) {
            $procs[$i] = proc_open(
                array_merge([PHP_BINARY, $worker, $startAt], $args),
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

    private function cleanup(): void
    {
        $db = db();
        foreach ($this->users as $id) {
            $db->delete('payment_chargebacks', ['user_id' => $id])->run();
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('user_blocks', ['user_id' => $id])->run();
            $db->delete('user_roles', ['user_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
    }
}
