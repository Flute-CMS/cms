<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\Packages\Currency\Handlers\DeleteCurrencyAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType as T;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Core\Stakes\Purse;
use Flute\Core\Stakes\Stakes;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentLedgerGuardsIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        $db = db();
        foreach ($this->users as $id) {
            foreach ($db->select('id')->from('payment_invoices')->where('user_id', $id)->run()->fetchAll() as $row) {
                $db->delete('payment_reversals', ['invoice_id' => (int) $row['id']])->run();
            }
            $db->delete('payment_chargebacks', ['user_id' => $id])->run();
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('user_blocks', ['user_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
        parent::tearDown();
    }

    public function test_refund_above_the_int_range_is_taken_back(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(25_000_000.00);

        self::assertTrue(payments()->processor()->applyReversal(new PaymentReversal(T::Refund, $tx, 'big_full')));
        self::assertSame(0.0, $this->balance($user));
    }

    public function test_manual_chargeback_after_a_won_dispute_takes_the_money_again(): void
    {
        $this->boot();
        config()->set('lk.dispute_debit_on_open', false);
        [$user, $tx] = $this->paidInvoice(100.0);

        payments()->processor()->markChargeback($tx, 'first');
        payments()->processor()->markChargeback($tx, 'double press');
        self::assertSame(0.0, $this->balance($user));

        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeWon, $tx, 'dp_won'));
        self::assertSame(100.0, $this->balance($user));

        payments()->processor()->markChargeback($tx, 'second');
        self::assertSame(0.0, $this->balance($user));
    }

    public function test_refund_during_a_debited_dispute_is_not_given_back_when_the_dispute_is_won(): void
    {
        $this->boot();
        config()->set('lk.dispute_debit_on_open', true);
        [$user, $tx] = $this->paidInvoice(100.0);
        [$other, $otherTx] = $this->paidInvoice(100.0);

        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeOpened, $tx, 'dp_open'));
        self::assertSame(0.0, $this->balance($user));
        self::assertTrue(payments()->processor()->applyReversal(new PaymentReversal(T::Refund, $tx, 're_1')));
        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeWon, $tx, 'dp_won'));
        self::assertSame(0.0, $this->balance($user), 'the payer got the money back from the gateway');

        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeOpened, $otherTx, 'dp_open2'));
        payments()->processor()->applyReversal(new PaymentReversal(T::Refund, $otherTx, 're_2', 3000));
        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeWon, $otherTx, 'dp_won2'));
        self::assertSame(70.0, $this->balance($other), 'won gives back what the partial refund left');
    }

    public function test_deleting_a_promo_code_keeps_its_paid_invoices_and_disputes(): void
    {
        $this->boot();
        [$user, $tx] = $this->paidInvoice(100.0);
        $code = 'PHPUNIT' . strtoupper(bin2hex(random_bytes(3)));
        db()
            ->insert('promo_codes')
            ->values([
                'code' => $code,
                'type' => 'amount',
                'value' => 1,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $promoId = (int) db()->select('id')->from('promo_codes')->where('code', $code)->run()->fetchColumn();
        db()->update('payment_invoices', ['promocode_id' => $promoId], ['transaction_id' => $tx])->run();
        config()->set('lk.dispute_debit_on_open', false);
        payments()->processor()->applyReversal(new PaymentReversal(T::DisputeOpened, $tx, 'dp_o'));

        try {
            PromoCode::findByPK($promoId)?->delete();

            self::assertCount(1, db()->select()->from('payment_invoices')->where('transaction_id', $tx)->fetchAll());
            self::assertCount(1, db()->select()->from('payment_chargebacks')->where('user_id', $user->id)->fetchAll());
            payments()->processor()->applyReversal(new PaymentReversal(T::DisputeLost, $tx, 'dp_l'));
            self::assertSame(0.0, $this->balance($user));
        } finally {
            db()->delete('promo_codes', ['id' => $promoId])->run();
        }
    }

    public function test_currency_with_invoices_is_not_deleted(): void
    {
        $this->boot();
        [, $tx] = $this->paidInvoice(100.0);
        db()->delete('currencies', ['code' => 'XTS'])->run();
        db()->insert('currencies')->values(['code' => 'XTS', 'minimum_value' => 1, 'exchange_rate' => 1])->run();
        $currencyId = (int) db()->select('id')->from('currencies')->where('code', 'XTS')->run()->fetchColumn();
        db()->update('payment_invoices', ['currency_id' => $currencyId], ['transaction_id' => $tx])->run();

        try {
            ( new DeleteCurrencyAction() )(PageContext::permissive(['id' => $currencyId]));

            self::assertCount(1, db()->select()->from('currencies')->where('id', $currencyId)->fetchAll());
            self::assertSame(
                $currencyId,
                (int) db()
                    ->select('currency_id')
                    ->from('payment_invoices')
                    ->where('transaction_id', $tx)
                    ->run()
                    ->fetchColumn(),
            );
        } finally {
            db()->update('payment_invoices', ['currency_id' => null], ['transaction_id' => $tx])->run();
            db()->delete('currencies', ['id' => $currencyId])->run();
        }
    }

    public function test_stake_key_longer_than_its_column_is_refused_and_a_repeat_answers_the_same_stake(): void
    {
        $this->bootApp();
        db()->delete('stakes', ['source' => 'phpunit'])->run();
        $purse = new class implements Purse {
            /** @var array<int, int> */
            public array $balance = [1 => 1000];

            public function take(int $owner, int $amount, string $ref): void
            {
                $this->balance[$owner] -= $amount;
            }

            public function give(int $owner, int $amount, string $ref): void
            {
                $this->balance[$owner] += $amount;
            }
        };
        $stakes = new Stakes();
        $stakes->registerPurse('phpunit.purse', $purse);
        $later = new DateTimeImmutable('+1 hour');

        try {
            try {
                db()->transaction(static fn() => $stakes->hold(
                    'phpunit.purse',
                    1,
                    100,
                    'phpunit',
                    str_repeat('r', 120),
                    'g',
                    $later,
                ));
                self::fail('a ref the column would cut must be refused');
            } catch (InvalidArgumentException) {
                self::assertSame(1000, $purse->balance[1]);
            }

            $first = db()->transaction(
                static fn() => $stakes->hold('phpunit.purse', 1, 100, 'phpunit', 'ref-1', 'g', $later),
            );
            $again = db()->transaction(
                static fn() => $stakes->hold('phpunit.purse', 1, 100, 'phpunit', 'ref-1', 'g', $later),
            );
            self::assertSame($first, $again);
            self::assertSame(900, $purse->balance[1]);
            self::assertTrue(db()->transaction(static fn() => $stakes->release('phpunit', 'ref-1', 'cancel')));
            self::assertSame(1000, $purse->balance[1]);
        } finally {
            db()->delete('stakes', ['source' => 'phpunit'])->run();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    /** @return array{0: User, 1: string} */
    private function paidInvoice(float $paid): array
    {
        $user = new User();
        $user->name = 'PHPUnit Ledger';
        $user->email = 'phpunit_ledger_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();
        $this->users[] = $user->id;

        $tx = 'phpunit-ledger-' . bin2hex(random_bytes(4));
        db()
            ->insert('payment_invoices')
            ->values([
                'gateway' => 'phpunit',
                'transaction_id' => $tx,
                'amount' => $paid,
                'original_amount' => $paid,
                'credited_amount' => $paid,
                'is_paid' => 1,
                'paid_at' => new DateTimeImmutable(),
                'user_id' => $user->id,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $id = (int) db()->select('id')->from('payment_invoices')->where('transaction_id', $tx)->run()->fetchColumn();
        user()->topup($paid, $user, 'payment', null, BalanceHistoryMeta::make()->invoiceId($id));

        return [$user, $tx];
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }
}
