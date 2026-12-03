<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Services\Purchase;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Throwable;

/**
 * The single balance-purchase path against a real database; race tests run two worker processes at the same instant.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PurchaseIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    private string $source = '';

    public function test_purchase_debits_once_delivers_in_the_transaction_and_announces_after_commit(): void
    {
        $this->boot();
        $user = $this->user(100);
        $events = [];
        $announceLevels = [];
        events()->addListener(PurchaseCompletedEvent::NAME, static function (PurchaseCompletedEvent $e) use (
            &$events,
        ): void {
            $events[] = [$e, db()->getDriver()->getTransactionLevel()];
        });
        events()->addListener(UserChangedEvent::NAME, static function () use (&$announceLevels): void {
            $announceLevels[] = db()->getDriver()->getTransactionLevel();
        });

        $seen = [];
        $result = Purchase::run(
            $user,
            40.0,
            $this->source,
            'order-1',
            function () use (&$seen, $user): string {
                $seen = [db()->getDriver()->getTransactionLevel(), $this->balance($user->id)];

                return 'goods';
            },
            BalanceHistoryMeta::make()->itemId(7)->itemName('VIP'),
            'VIP for 30 days',
        );

        self::assertSame([1, 60.0], $seen, 'deliver runs inside the transaction, after the debit');
        self::assertSame(60.0, $this->balance($user->id));
        self::assertSame(60.0, round($user->balance, 2));
        self::assertFalse($result->replayed);
        self::assertFalse($result->refunded);
        self::assertSame(40.0, $result->amount);
        self::assertSame('goods', $result->delivered);

        $ledger = $this->ledger($user->id);
        self::assertCount(1, $ledger);
        self::assertSame($result->ledgerId, (int) $ledger[0]['id']);
        self::assertSame(BalanceHistory::TYPE_PURCHASE, $ledger[0]['type']);
        self::assertSame(-40.0, round((float) $ledger[0]['amount'], 2));
        self::assertSame($this->source, $ledger[0]['source']);
        self::assertSame('VIP for 30 days', $ledger[0]['description']);
        $meta = json_decode((string) $ledger[0]['additional'], true);
        self::assertSame(7, $meta['item_id']);
        self::assertSame('order-1', $meta['reference']);

        self::assertCount(1, $events);
        [$event, $level] = $events[0];
        self::assertSame(0, $level, 'the event follows the commit');
        self::assertSame($user->id, $event->user->id);
        self::assertSame(40.0, $event->amount);
        self::assertSame($this->source, $event->source);
        self::assertSame('order-1', $event->reference);
        self::assertSame($result->purchaseId, $event->purchaseId);
        self::assertSame($result->ledgerId, $event->ledgerId);
        self::assertSame([0], $announceLevels);

        $outbox = $this->outbox();
        self::assertCount(1, $outbox);
        self::assertSame($result->purchaseId, $outbox[0]['data']['purchase_id']);
        self::assertSame($user->id, $outbox[0]['data']['user_id']);
    }

    public function test_failed_delivery_rolls_the_debit_back_and_announces_nothing(): void
    {
        $this->boot();
        $user = $this->user(100);
        $fired = 0;
        events()->addListener(PurchaseCompletedEvent::NAME, static function () use (&$fired): void {
            $fired++;
        });
        events()->addListener(UserChangedEvent::NAME, static function () use (&$fired): void {
            $fired++;
        });

        try {
            Purchase::run($user, 40.0, $this->source, 'order-fail', static function (): never {
                throw new RuntimeException('out of stock');
            });
            self::fail('Expected the delivery error');
        } catch (RuntimeException $e) {
            self::assertSame('out of stock', $e->getMessage());
        }

        self::assertSame(100.0, $this->balance($user->id));
        self::assertSame(100.0, round($user->balance, 2), 'the entity is not left with the rolled-back balance');
        self::assertSame([], $this->ledger($user->id));
        self::assertSame(0, $this->purchases($user->id));
        self::assertSame([], $this->outbox());
        self::assertSame(0, $fired);

        // The key was not burned by the failure.
        $retry = Purchase::run($user, 40.0, $this->source, 'order-fail', static fn(): null => null);
        self::assertFalse($retry->replayed);
        self::assertSame(60.0, $this->balance($user->id));
    }

    public function test_refusals_charge_nothing_and_do_not_deliver(): void
    {
        $this->boot();
        $poor = $this->user(10);
        $blocked = $this->user(100);
        $this->openChargeback($blocked);
        $delivered = 0;
        $deliver = static function () use (&$delivered): void {
            $delivered++;
        };

        try {
            Purchase::run($poor, 25.5, $this->source, 'poor', $deliver);
            self::fail('Expected BalanceNotEnoughException');
        } catch (BalanceNotEnoughException $e) {
            self::assertSame(15.5, round($e->getNeededSum(), 2));
        }

        try {
            Purchase::run($blocked, 10.0, $this->source, 'blocked', $deliver);
            self::fail('Expected WalletException');
        } catch (WalletException $e) {
            self::assertSame(__('wallet.errors.purchases_blocked'), $e->getMessage());
        }

        foreach ([0.0, -5.0, 0.004, NAN, INF] as $i => $price) {
            try {
                Purchase::run($blocked, $price, $this->source, 'bad-price-' . $i, $deliver);
                self::fail('Expected InvalidArgumentException for price #' . $i);
            } catch (InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }

        foreach ([['', 'ref'], [$this->source, ' '], [$this->source, str_repeat('x', 192)]] as [$source, $reference]) {
            try {
                Purchase::run($blocked, 10.0, $source, $reference, $deliver);
                self::fail('Expected InvalidArgumentException for the key');
            } catch (InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }

        self::assertSame(0, $delivered);
        self::assertSame(10.0, $this->balance($poor->id));
        self::assertSame(100.0, $this->balance($blocked->id));
        self::assertSame([], $this->ledger($poor->id));
        self::assertSame([], $this->ledger($blocked->id));
        self::assertSame(0, $this->purchases($poor->id) + $this->purchases($blocked->id));
        self::assertSame([], $this->outbox());
    }

    public function test_repeat_with_the_same_key_charges_once_and_returns_the_first_result(): void
    {
        $this->boot();
        $user = $this->user(100);
        $other = $this->user(100);
        $delivered = 0;
        $fired = 0;
        events()->addListener(PurchaseCompletedEvent::NAME, static function () use (&$fired): void {
            $fired++;
        });
        $deliver = static function () use (&$delivered): void {
            $delivered++;
        };

        $first = Purchase::run($user, 40.0, $this->source, 'order-2', $deliver);
        // A retry after a price change is still the same order: what was charged stands.
        $second = Purchase::run($user, 55.0, $this->source, 'order-2', $deliver);

        self::assertTrue($second->replayed);
        self::assertSame($first->purchaseId, $second->purchaseId);
        self::assertSame($first->ledgerId, $second->ledgerId);
        self::assertSame(40.0, $second->amount);
        self::assertSame(1, $delivered);
        self::assertSame(1, $fired);
        self::assertSame(60.0, $this->balance($user->id));
        self::assertCount(1, $this->ledger($user->id));
        self::assertCount(1, $this->outbox());

        try {
            Purchase::run($other, 40.0, $this->source, 'order-2', $deliver);
            self::fail('Expected LogicException: the key belongs to another buyer');
        } catch (LogicException $e) {
            self::assertNotSame('', $e->getMessage());
        }
        self::assertSame(100.0, $this->balance($other->id));
        self::assertSame(1, $delivered);

        // A repeat of a purchase that already happened is not refused by a later block.
        $this->openChargeback($user);
        self::assertTrue(Purchase::run($user, 40.0, $this->source, 'order-2', $deliver)->replayed);
    }

    public function test_two_processes_with_one_key_charge_once(): void
    {
        $this->boot();
        $user = $this->user(100);

        $results = $this->race([
            [(string) $user->id, '40', $this->source, 'race-same'],
            [(string) $user->id, '40', $this->source, 'race-same'],
        ]);

        $kinds = array_map(static fn(string $r): string => explode(':', $r)[0], $results);
        sort($kinds);
        self::assertSame(['new', 'replayed'], $kinds, implode(' | ', $results));
        self::assertSame(explode(':', $results[0])[1], explode(':', $results[1])[1]);
        self::assertSame(60.0, $this->balance($user->id));
        self::assertCount(1, $this->ledger($user->id));
        self::assertSame(1, $this->purchases($user->id));
    }

    public function test_two_processes_with_different_keys_cannot_overdraw(): void
    {
        $this->boot();
        $user = $this->user(100);

        $results = $this->race([
            [(string) $user->id, '70', $this->source, 'race-a'],
            [(string) $user->id, '70', $this->source, 'race-b'],
        ]);

        $won = array_filter($results, static fn(string $r): bool => str_starts_with($r, 'new:'));
        $refused = array_filter($results, static fn(string $r): bool => str_starts_with(
            $r,
            BalanceNotEnoughException::class,
        ));
        self::assertCount(1, $won, implode(' | ', $results));
        self::assertCount(1, $refused, implode(' | ', $results));
        self::assertSame(30.0, $this->balance($user->id));
        self::assertCount(1, $this->ledger($user->id));
    }

    public function test_buyers_with_different_keys_at_one_moment_never_deadlock(): void
    {
        $this->boot();
        $jobs = [];
        $buyers = [];
        for ($i = 0; $i < 8; $i++) {
            $buyers[$i] = $this->user(100);
            $jobs[$i] = [(string) $buyers[$i]->id, '40', $this->source, 'gap-' . $i];
        }

        $results = $this->race($jobs);

        foreach ($results as $i => $result) {
            self::assertStringStartsWith('new:', $result, implode(' | ', $results));
            self::assertSame(60.0, $this->balance($buyers[$i]->id));
        }
    }

    public function test_buyers_whose_delivery_writes_one_shared_row_all_buy(): void
    {
        $this->boot();
        db()->execute('DROP TABLE IF EXISTS purchase_race_stock');
        db()->execute(
            'CREATE TABLE purchase_race_stock (id int auto_increment primary key, ref varchar(64) unique, n int)',
        );
        db()->execute("INSERT INTO purchase_race_stock (ref, n) VALUES ('stock', 100)");

        try {
            $jobs = [];
            $buyers = [];
            for ($i = 0; $i < 8; $i++) {
                $buyers[$i] = $this->user(100);
                $jobs[$i] = [(string) $buyers[$i]->id, '40', $this->source, 'stock-' . $i, 'stock'];
            }

            $results = $this->race($jobs);

            foreach ($results as $i => $result) {
                self::assertStringStartsWith('new:', $result, implode(' | ', $results));
                self::assertSame(60.0, $this->balance($buyers[$i]->id));
            }
            self::assertSame(
                92,
                (int) db()->query("SELECT n FROM purchase_race_stock WHERE ref = 'stock'")->fetchColumn(),
            );
        } finally {
            db()->execute('DROP TABLE IF EXISTS purchase_race_stock');
        }
    }

    public function test_refund_returns_the_money_once(): void
    {
        $this->boot();
        $user = $this->user(100);
        $announced = [];
        events()->addListener(UserChangedEvent::NAME, static function () use (&$announced): void {
            $announced[] = db()->getDriver()->getTransactionLevel();
        });

        $heard = [];
        events()->addListener(PurchaseRefundedEvent::NAME, static function (PurchaseRefundedEvent $e) use (
            &$heard,
        ): void {
            $heard[] = [
                $e->user->id,
                $e->amount,
                $e->source,
                $e->reference,
                $e->purchaseId,
                $e->ledgerId,
                db()->getDriver()->getTransactionLevel(),
            ];
        });

        $bought = Purchase::run($user, 40.0, $this->source, 'order-3', static fn(): null => null);
        $first = Purchase::refund($this->source, 'order-3', 'Order cancelled');
        $second = Purchase::refund($this->source, 'order-3');

        self::assertSame($bought->purchaseId, $first->purchaseId);
        self::assertTrue($first->refunded);
        self::assertFalse($first->replayed);
        self::assertSame(40.0, $first->amount);
        self::assertTrue($second->refunded);
        self::assertTrue($second->replayed);
        self::assertSame(100.0, $this->balance($user->id));
        self::assertSame([0, 0], $announced, 'one announcement per money movement, each after its commit');

        $ledger = $this->ledger($user->id);
        self::assertCount(2, $ledger);
        self::assertSame(BalanceHistory::TYPE_REFUND, $ledger[1]['type']);
        self::assertSame(
            [[$user->id, 40.0, $this->source, 'order-3', $bought->purchaseId, (int) $ledger[1]['id'], 0]],
            $heard,
            'the refund is announced once, after its commit, with the refund ledger row',
        );
        $outbox = $this->outbox(PurchaseRefundedEvent::NAME);
        self::assertCount(1, $outbox);
        self::assertSame([$bought->purchaseId, $user->id, (int) $ledger[1]['id']], [
            $outbox[0]['data']['purchase_id'],
            $outbox[0]['data']['user_id'],
            $outbox[0]['data']['ledger_id'],
        ]);
        self::assertSame(40.0, round((float) $ledger[1]['amount'], 2));
        self::assertSame($this->source, $ledger[1]['source']);
        self::assertSame('Order cancelled', $ledger[1]['description']);

        // The key stays taken: a refunded order is not bought again by a late retry.
        $late = Purchase::run($user, 40.0, $this->source, 'order-3', static fn(): null => null);
        self::assertTrue($late->replayed);
        self::assertTrue($late->refunded);
        self::assertSame(100.0, $this->balance($user->id));

        $this->expectException(PaymentException::class);
        Purchase::refund($this->source, 'never-bought');
    }

    public function test_partial_refunds_add_up_to_the_price_and_never_beyond(): void
    {
        $this->boot();
        $user = $this->user(100);
        Purchase::run($user, 60.0, $this->source, 'order-part', static fn(): null => null);

        $events = [];
        events()->addListener(PurchaseRefundedEvent::NAME, static function (PurchaseRefundedEvent $e) use (
            &$events,
        ): void {
            $events[] = [$e->amount, $e->full];
        });

        $seen = null;
        $first = Purchase::refund($this->source, 'order-part', amount: 20.0, within: function (float $returned) use (
            &$seen,
            $user,
        ): string {
            $seen = [$returned, db()->getDriver()->getTransactionLevel(), $this->balance($user->id)];

            return 'revoked';
        });

        self::assertSame([20.0, 1, 60.0], $seen, 'the caller works inside the refund transaction, after the credit');
        self::assertSame('revoked', $first->delivered);
        self::assertFalse($first->refunded);
        self::assertSame(20.0, $first->refundedAmount);
        self::assertSame(60.0, $this->balance($user->id));

        $caught = null;
        try {
            Purchase::refund($this->source, 'order-part', amount: 40.01);
        } catch (PaymentException $e) {
            $caught = $e;
        }
        self::assertSame(
            'Refund is more than is left of the purchase',
            $caught?->getMessage(),
            'A refund above what is left must be refused.',
        );
        self::assertSame(60.0, $this->balance($user->id));

        $caught = null;
        try {
            Purchase::refund($this->source, 'order-part', amount: 10.0, within: static function (): never {
                throw new RuntimeException('goods are gone');
            });
        } catch (Throwable $e) {
            $caught = $e;
        }
        self::assertSame(
            [RuntimeException::class, 'goods are gone'],
            [$caught ? $caught::class : null, $caught?->getMessage()],
            'A throw from the caller must reach it.',
        );
        self::assertSame(60.0, $this->balance($user->id), 'a failed take-back undoes the refund');

        $rest = Purchase::refund($this->source, 'order-part');
        self::assertTrue($rest->refunded);
        self::assertSame(60.0, $rest->refundedAmount);
        self::assertSame(100.0, $this->balance($user->id));
        self::assertTrue(Purchase::refund($this->source, 'order-part', amount: 5.0)->replayed);
        self::assertSame(100.0, $this->balance($user->id));

        self::assertSame([[20.0, false], [40.0, true]], $events);
        self::assertCount(2, $this->outbox(PurchaseRefundedEvent::NAME));

        $this->expectException(InvalidArgumentException::class);
        Purchase::refund($this->source, 'order-part', amount: 0.0);
    }

    public function test_the_recorded_refund_sum_never_exceeds_the_price(): void
    {
        $this->boot();
        $user = $this->user(300);

        Purchase::run($user, 50.0, $this->source, 'sum-full', static fn(): null => null);
        self::assertSame(50.0, Purchase::refund($this->source, 'sum-full')->refundedAmount);
        self::assertSame('50.00', $this->refundedColumn('sum-full'), 'a full refund records the price, not twice it');

        Purchase::run($user, 100.0, $this->source, 'sum-parts', static fn(): null => null);
        Purchase::refund($this->source, 'sum-parts', amount: 30.0);
        Purchase::refund($this->source, 'sum-parts', amount: 30.0);
        self::assertSame('60.00', $this->refundedColumn('sum-parts'));
        Purchase::refund($this->source, 'sum-parts');
        self::assertSame('100.00', $this->refundedColumn('sum-parts'));

        Purchase::run($user, 100.0, $this->source, 'sum-thirds', static fn(): null => null);
        foreach ([33.33, 33.33, 33.33, 0.01] as $part) {
            Purchase::refund($this->source, 'sum-thirds', amount: $part);
        }
        self::assertSame('100.00', $this->refundedColumn('sum-thirds'));
        self::assertSame(300.0, $this->balance($user->id));
    }

    public function test_a_partial_refund_repeated_with_its_key_returns_the_money_once(): void
    {
        $this->boot();
        $user = $this->user(100);
        Purchase::run($user, 100.0, $this->source, 'keyed', static fn(): null => null);
        $heard = 0;
        events()->addListener(PurchaseRefundedEvent::NAME, static function () use (&$heard): void {
            $heard++;
        });

        $first = Purchase::refund($this->source, 'keyed', amount: 30.0, refundKey: 'item-1');
        $again = Purchase::refund($this->source, 'keyed', amount: 30.0, refundKey: 'item-1');
        self::assertFalse($first->replayed);
        self::assertTrue($again->replayed);
        self::assertSame(30.0, $again->refundedAmount);
        self::assertSame(30.0, $this->balance($user->id));
        self::assertSame(1, $heard);

        // Another key of the same purchase, and the same key of another purchase, are refunds of their own.
        self::assertFalse(Purchase::refund($this->source, 'keyed', amount: 30.0, refundKey: 'item-2')->replayed);
        Purchase::run($user, 20.0, $this->source, 'keyed-other', static fn(): null => null);
        self::assertFalse(Purchase::refund($this->source, 'keyed-other', amount: 5.0, refundKey: 'item-1')->replayed);
        self::assertSame(45.0, $this->balance($user->id));
        self::assertSame('60.00', $this->refundedColumn('keyed'));

        $results = $this->race([
            [(string) $user->id, '10', $this->source, 'keyed', 'refund', 'item-3'],
            [(string) $user->id, '10', $this->source, 'keyed', 'refund', 'item-3'],
        ]);
        self::assertSame(['refunded:70', 'refunded:70'], $results, implode(' | ', $results));
        self::assertSame(55.0, $this->balance($user->id));
    }

    public function test_two_refunds_at_one_moment_cannot_return_more_than_was_paid(): void
    {
        $this->boot();
        $user = $this->user(100);
        Purchase::run($user, 100.0, $this->source, 'race-refund', static fn(): null => null);

        $results = $this->race([
            [(string) $user->id, '60', $this->source, 'race-refund', 'refund'],
            [(string) $user->id, '60', $this->source, 'race-refund', 'refund'],
        ]);

        sort($results);
        self::assertSame('refunded:60', $results[1], implode(' | ', $results));
        self::assertStringStartsWith(PaymentException::class, $results[0], implode(' | ', $results));
        self::assertSame(60.0, $this->balance($user->id));
    }

    public function test_purchase_and_refund_refuse_to_run_inside_another_transaction(): void
    {
        $this->boot();
        $user = $this->user(100);
        Purchase::run($user, 10.0, $this->source, 'order-4', static fn(): null => null);
        $delivered = 0;

        db()->begin();
        try {
            foreach ([
                static fn() => Purchase::run($user, 40.0, 'x', 'nested', static function () use (&$delivered): void {
                    $delivered++;
                }),
                fn() => Purchase::refund($this->source, 'order-4'),
            ] as $call) {
                try {
                    $call();
                    self::fail('Expected LogicException');
                } catch (LogicException $e) {
                    self::assertNotSame('', $e->getMessage());
                }
            }
        } finally {
            db()->rollback();
        }

        self::assertSame(0, $delivered);
        self::assertSame(90.0, $this->balance($user->id));
        self::assertCount(1, $this->ledger($user->id));
    }

    protected function tearDown(): void
    {
        if ($this->users !== []) {
            $db = db();
            foreach ($this->users as $id) {
                $db->delete('balance_purchases', ['user_id' => $id])->run();
                $db->delete('payment_chargebacks', ['user_id' => $id])->run();
                $db->delete('balance_histories', ['user_id' => $id])->run();
                $db->delete('payment_invoices', ['user_id' => $id])->run();
                $db->delete('users', ['id' => $id])->run();
            }
            $db
                ->delete('outbox_events')
                ->where('payload', 'LIKE', '%' . $this->source . '%')
                ->run();
        }

        parent::tearDown();
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->source = 'phpunit_' . bin2hex(random_bytes(6));
    }

    private function user(float $balance): User
    {
        $user = new User();
        $user->name = 'PHPUnit Purchase';
        $user->email = 'phpunit_purchase_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $balance;
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    private function openChargeback(User $user): void
    {
        $now = new DateTimeImmutable();
        $invoiceId = db()
            ->insert('payment_invoices')
            ->values([
                'gateway' => 'phpunit',
                'transaction_id' => 'phpunit-pur-' . bin2hex(random_bytes(4)),
                'amount' => 100,
                'original_amount' => 100,
                'is_paid' => 1,
                'paid_at' => $now,
                'user_id' => $user->id,
                'created_at' => $now,
            ])
            ->run();
        db()
            ->insert('payment_chargebacks')
            ->values(['user_id' => $user->id, 'invoice_id' => $invoiceId, 'amount' => 100, 'created_at' => $now])
            ->run();
    }

    private function balance(int $userId): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $userId)->run()->fetchColumn(), 2);
    }

    /** @return list<array<string, mixed>> */
    private function ledger(int $userId): array
    {
        return db()->select()->from('balance_histories')->where('user_id', $userId)->orderBy('id')->fetchAll();
    }

    private function refundedColumn(string $reference): string
    {
        return (string) db()
            ->select('refunded_amount')
            ->from('balance_purchases')
            ->where('source', $this->source)
            ->where('reference', $reference)
            ->run()
            ->fetchColumn();
    }

    private function purchases(int $userId): int
    {
        return db()->select()->from('balance_purchases')->where('user_id', $userId)->count();
    }

    /** @return list<array<string, mixed>> decoded payloads of this test's outbox rows */
    private function outbox(string $event = PurchaseCompletedEvent::NAME): array
    {
        $rows = db()
            ->select('payload')
            ->from('outbox_events')
            ->where('event', $event)
            ->where('payload', 'LIKE', '%' . $this->source . '%')
            ->fetchAll();

        return array_map(static fn(array $row): array => json_decode((string) $row['payload'], true), $rows);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string}> $jobs [userId, price, source, reference]
     * @return list<string> worker outputs, in job order
     */
    private function race(array $jobs): array
    {
        $startAt = (string) ( microtime(true) + 1.5 );
        $worker = __DIR__ . '/Fixtures/purchase-race-worker.php';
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
}
